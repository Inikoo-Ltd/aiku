#!/usr/bin/env python3
"""
Discord direct message to one engineer on unexpected SSH logins (INI-600), an alert in aiku's
Verba Alerts feed through the server-alerts webhook when SERVER_ALERTS_TOKEN is set (INI-626), and a
Pushover emergency for a key not allowed when PUSHOVER_APP_TOKEN and PUSHOVER_USER_KEY are set
(INI-624). Deploys and DB tunnels log in all day, so only these are reported:
  - any root login
  - a key that is not allowed for that user in the config (or a login without a key)
  - an allowed key from an address its rule does not cover
The same login (reason, account, key, address) is sent at most once every 12 hours, root
included; every one is still written to syslog. A key not allowed for that user is marked 🚨.
A key allowed as `info` is reported too, but as information (ℹ️), not as an alert.

Runs every minute from cron (devops/cron/ssh-alert), reading sshd's own journal entries
from where the previous run stopped. Alerts that cannot be delivered stay queued and are
retried; the shared webhook then gets a notice without any login detail.

Discord and aiku are not fully trusted: a message carries what is needed to act (server, time, reason,
address, first 8 characters of the key id) with the account and the key's owner cut to two
letters (aiku shows as ai…), or the key's `label` from the config in place of its owner. The
full values are written to this server's syslog.

Install: see devops/audit/README.md.

Usage: ssh-alert.py [--self-test] [--dry-run] [--test] [--seed AUTH_LOG...]
  --dry-run  prints what the next run would send, changes nothing
  --test     sends one real direct message, one aiku alert (resolved at once) and one Pushover
             notification, each when configured

aiku reads SERVER_ALERTS_TOKEN and SERVER_ALERTS_URL (else https://APP_DOMAIN/webhooks/server-alerts)
from /etc/aiku-alerts.env first, then the app's .env.
  --seed     learns the addresses already in these logs and starts the journal from now
"""

import datetime
import glob
import gzip
import ipaddress
import json
import os
import re
import socket
import subprocess
import sys
import syslog
import urllib.parse
import urllib.request

CONFIG_FILE = os.environ.get('SSH_ALERT_CONFIG', '/etc/aiku-ssh-alert.conf')
STATE_FILE = os.environ.get('SSH_ALERT_STATE', '/var/lib/aiku-ssh-alert/state.json')
ENV_FILES = ['/etc/aiku-alerts.env', '/home/aiku/aiku/current/.env']
KEY_FILES = ['/root/.ssh/authorized_keys', '/home/*/.ssh/authorized_keys', '/var/lib/postgresql/.ssh/authorized_keys']
PUSHOVER_API = os.environ.get('SSH_ALERT_PUSHOVER_API', 'https://api.pushover.net/1/messages.json')

# Both fields are set by journald, not by the sender, so `logger` cannot forge a login.
JOURNAL = ['journalctl', '_SYSTEMD_UNIT=ssh.service', '_UID=0', '-q', '--no-pager', '-o', 'json']

ACCEPTED = re.compile(r'^Accepted (\S+) for (\S+) from (\S+) port \d+ ssh2(?:: \S+ (SHA256:\S+))?')
AUTH_LOG_LINE = re.compile(r'^\S+ \S+ sshd(?:-session)?\[\d+\]: (Accepted .*)$')
SEEN = re.compile(r'^seen(?:/(\d+))?$')
NOT_ALLOWED = 'key not allowed for this user'
TEAM_LOGIN = 'team login'

REPEAT_AFTER_SECONDS = 12 * 3600
MAX_PENDING = 100
FALLBACK_EVERY_SECONDS = 6 * 3600
AIKU_TITLE_LIMIT = 250
AIKU_BODY_LIMIT = 4000


def parse_config(text):
    config = {'discord_user': None, 'rules': [], 'labels': {}, 'errors': []}
    for number, line in enumerate(text.splitlines(), 1):
        words = line.split('#')[0].split()
        if not words:
            continue
        if words[0] == 'discord_user' and len(words) == 2:
            config['discord_user'] = words[1]
        elif words[0] == 'label' and len(words) > 2:
            config['labels'][words[1]] = ' '.join(words[2:])
        elif words[0] == 'allow' and len(words) == 4 and valid_source(words[3]):
            config['rules'].append((words[1], words[2].split(','), words[3]))
        else:
            config['errors'].append(f'config line {number} is not understood and is ignored')
    return config


def valid_source(source):
    if source in ('any', 'info'):
        return True
    seen = SEEN.match(source)
    if seen:
        return seen[1] is None or 8 <= int(seen[1]) <= 32
    try:
        ipaddress.ip_network(source, strict=False)
        return True
    except ValueError:
        return False


def address_mark(address, source):
    bits = SEEN.match(source)[1]
    if bits is None:
        return address
    if ':' in address:
        bits = 64
    return str(ipaddress.ip_network(f'{address}/{bits}', strict=False))


def covers(source, address):
    return source == 'any' or ipaddress.ip_address(address) in ipaddress.ip_network(source, strict=False)


def judge(login, rules, seen):
    """Returns why this login deserves an alert ([] when it does not) and records new addresses in seen."""
    method, user, address, fingerprint = login
    reasons = ['root login'] if user == 'root' else []

    sources = [source for key, users, source in rules
               if method == 'publickey' and key == fingerprint and ('*' in users or user in users)]
    if not sources:
        reasons.append(NOT_ALLOWED)
    elif not any(covers(source, address) for source in sources if source != 'info' and not SEEN.match(source)):
        learning = [source for source in sources if SEEN.match(source)]
        if 'info' in sources:
            reasons.append(TEAM_LOGIN)
        elif not learning:
            reasons.append('allowed key from an address its rule does not cover')
        else:
            mark = address_mark(address, learning[0])
            known = seen.setdefault(fingerprint, [])
            if mark not in known:
                known.append(mark)
                reasons.append('first login from this address')
    return reasons


def parse_login(message):
    found = ACCEPTED.match(message)
    return found.groups() if found else None


def key_names():
    names = {}
    for pattern in KEY_FILES:
        for path in glob.glob(pattern):
            listed = subprocess.run(['ssh-keygen', '-lf', path], capture_output=True, text=True, errors='replace')
            for line in listed.stdout.splitlines():
                parts = line.split(' ', 2)
                if len(parts) == 3:
                    names[parts[1]] = parts[2].rsplit(' ', 1)[0]
    return names


def mark_of(reasons):
    if NOT_ALLOWED in reasons:
        return '🚨'
    return 'ℹ️' if reasons == [TEAM_LOGIN] else '•'


def counted(grouped):
    return [f'{mark} {stamps[0]} {text}' + (f' (×{len(stamps)})' if len(stamps) > 1 else '')
            for (mark, text), stamps in grouped.items()]


def header(host, lines):
    title = 'ℹ️ **SSH logins' if all(line.startswith('ℹ️') for line in lines) else '🔐 **SSH alert'
    return f'{title} on {host}** (full detail: syslog on the server)'


def masked(name):
    return '@'.join(f'{part[:2]}…' for part in name.split('@'))


def alerts_for(entries, config, seen, sent, now, find_names):
    """
    Returns (lines for Discord, lines for syslog). Discord gets no full name or key id, and no
    login that sent already holds from the last 12 hours.
    """
    brief, detail, names = {}, {}, None
    for login_id in [login_id for login_id, at in sent.items() if now - at >= REPEAT_AFTER_SECONDS]:
        del sent[login_id]
    first_now = set()
    for stamp, message in entries:
        if not message.startswith('Accepted '):
            continue
        login = parse_login(message)
        try:
            reasons = judge(login, config['rules'], seen) if login else None
        except ValueError:
            reasons = None
        if reasons is None:
            brief.setdefault(('•', 'unreadable login line'), []).append(stamp)
            detail.setdefault(('•', f'unreadable login line: {message[:300]}'), []).append(stamp)
        elif reasons:
            method, user, address, fingerprint = login
            names = find_names() if names is None else names
            owner = names.get(fingerprint)
            key = f'{fingerprint} ({owner or "not in any authorized_keys"})' if fingerprint else method
            why = ', '.join(reasons)
            short = fingerprint.removeprefix('SHA256:')[:8] if fingerprint else f'none ({method})'
            whose = config['labels'].get(fingerprint) or (f'`{masked(owner)}`' if owner else 'unknown owner')
            mark = mark_of(reasons)
            detail.setdefault((mark, f'{user} from {address}: {why}. Key {key}'), []).append(stamp)
            login_id = f'{why}|{user}|{fingerprint or method}|{address}'
            if login_id not in sent or login_id in first_now:
                first_now.add(login_id)
                sent[login_id] = now
                text = f'{why}: `{masked(user)}` from `{address}`, key `{short}` of {whose}'
                brief.setdefault((mark, text), []).append(stamp)

    return counted(brief), counted(detail)


def journal(*arguments):
    result = subprocess.run(JOURNAL + list(arguments), capture_output=True, text=True, errors='replace', timeout=120)
    if result.returncode not in (0, 1) or (result.returncode == 1 and result.stderr.strip()):
        raise RuntimeError(result.stderr.strip() or f'journalctl exited {result.returncode}')
    return [json.loads(line) for line in result.stdout.splitlines() if line]


def stamp_of(at):
    local = at.astimezone(datetime.timezone(datetime.timedelta(hours=8)))
    return f'{local:%d %b %H:%M:%S} MYT ({at:%H:%M} UTC)'


def read_journal(cursor):
    """Returns (entries, new cursor, problem)."""
    problem = None
    try:
        records = journal(f'--after-cursor={cursor}') if cursor else journal('--since=-2min')
    except RuntimeError as error:
        problem = str(error)
        records = journal('--since=-1h')

    entries = []
    for record in records:
        message = record.get('MESSAGE')
        if isinstance(message, list):
            message = bytes(message).decode(errors='replace')
        at = datetime.datetime.fromtimestamp(int(record['__REALTIME_TIMESTAMP']) / 1e6, datetime.timezone.utc)
        entries.append((stamp_of(at), message or ''))

    return entries, records[-1]['__CURSOR'] if records else cursor, problem


def env_value(name):
    for path in ENV_FILES:
        try:
            with open(path, errors='replace') as handle:
                for line in handle:
                    if line.startswith(name + '='):
                        value = line.split('=', 1)[1].strip().strip('"\'')
                        if value:
                            return value
        except OSError:
            continue
    return None


def post(url, payload, token=None):
    headers = {'Content-Type': 'application/json', 'User-Agent': 'DiscordBot (ssh-alert, 1.0)'}
    if token:
        headers['Authorization'] = f'Bot {token}'
    request = urllib.request.Request(url, json.dumps(payload).encode(), headers)
    with urllib.request.urlopen(request, timeout=15) as response:
        body = response.read()
    return json.loads(body) if body else {}


def direct_message(discord_user, text):
    token = env_value('DISCORD_BOT_TOKEN')
    if not token:
        raise RuntimeError('no DISCORD_BOT_TOKEN in ' + ' or '.join(ENV_FILES))
    if not discord_user:
        raise RuntimeError(f'no discord_user in {CONFIG_FILE}')
    api = 'https://discord.com/api/v10'
    channel = post(f'{api}/users/@me/channels', {'recipient_id': discord_user}, token)['id']
    post(f'{api}/channels/{channel}/messages', {'content': text, 'allowed_mentions': {'parse': []}}, token)


def aiku_address():
    address = env_value('SERVER_ALERTS_URL')
    if address:
        return address
    domain = env_value('APP_DOMAIN')
    return f'https://{domain}/webhooks/server-alerts' if domain else None


def aiku_payload(key, state, text):
    title, _, body = text.partition('\n')
    return {'key': key, 'state': state, 'title': title[:AIKU_TITLE_LIMIT], 'body': body[:AIKU_BODY_LIMIT]}


def aiku_alert(key, state, text):
    """Returns False when aiku's server-alerts webhook is not configured on this server."""
    token, address = env_value('SERVER_ALERTS_TOKEN'), aiku_address()
    if not token or not address:
        return False
    headers = {'Content-Type': 'application/json', 'Accept': 'application/json',
               'Authorization': f'Bearer {token}', 'User-Agent': 'aiku-ssh-alert'}
    request = urllib.request.Request(address, json.dumps(aiku_payload(key, state, text)).encode(), headers)
    with urllib.request.urlopen(request, timeout=15):
        return True


def alert_key(host, lines):
    """One open aiku alert per server, with team logins apart so they do not bury the real alerts."""
    return f'ssh-logins:{host}' if all(line.startswith('ℹ️') for line in lines) else f'ssh:{host}'


def plain(text):
    return text.replace('**', '').replace('`', '')


def push_priority(lines):
    """Pushover is for emergencies only: None keeps everything else off the phones."""
    return 2 if any(line.startswith('🚨') for line in lines) else None


def pushover_fields(text, priority, token, user):
    title, _, body = plain(text).partition('\n')
    fields = {'token': token, 'user': user, 'title': title[:250], 'message': (body or title)[:1024],
              'priority': str(priority)}
    if priority == 2:
        fields['retry'] = env_value('PUSHOVER_RETRY') or '60'
        fields['expire'] = env_value('PUSHOVER_EXPIRE') or '3600'
    return fields


def push_alert(text, priority):
    """Returns False when Pushover is not configured on this server."""
    token, user = env_value('PUSHOVER_APP_TOKEN'), env_value('PUSHOVER_USER_KEY')
    if not token or not user:
        return False
    body = urllib.parse.urlencode(pushover_fields(text, priority, token, user)).encode()
    request = urllib.request.Request(PUSHOVER_API, body, {'User-Agent': 'aiku-ssh-alert'})
    with urllib.request.urlopen(request, timeout=15) as response:
        answer = json.loads(response.read() or b'{}')
    if answer.get('status') != 1:
        raise RuntimeError(f'Pushover did not accept the message: {answer.get("errors")}')
    return True


def deliver(text, priority, discord_user, key, state='firing'):
    """Returns the channels that took the message, logging the ones that failed."""
    reached = []
    for channel, send in (('Discord', lambda: direct_message(discord_user, text)),
                          ('aiku', lambda: aiku_alert(key, state, text)),
                          ('Pushover', lambda: priority is None or push_alert(text, priority))):
        try:
            if send() is not False:
                reached.append(channel)
        except Exception as error:
            syslog.syslog(syslog.LOG_ERR, f'could not send to {channel}: {error}')
    return reached


def chunk(header, lines):
    """Splits lines into (message, number of lines in it) pairs under Discord's 2000 characters."""
    chunks, body = [], []
    for line in lines:
        line = line[:1500]
        if body and len('\n'.join([header, *body, line])) > 1900:
            chunks.append(('\n'.join([header, *body]), len(body)))
            body = []
        body.append(line)
    if body:
        chunks.append(('\n'.join([header, *body]), len(body)))
    return chunks


def load_state():
    try:
        with open(STATE_FILE) as handle:
            return json.load(handle)
    except FileNotFoundError:
        return {}
    except ValueError:
        os.replace(STATE_FILE, STATE_FILE + '.broken')
        return {'pending': ['• the alert state was unreadable and has been reset; known addresses are forgotten']}


def save_state(state):
    os.makedirs(os.path.dirname(STATE_FILE), mode=0o700, exist_ok=True)
    with open(STATE_FILE + '.new', 'w') as handle:
        json.dump(state, handle)
        handle.flush()
        os.fsync(handle.fileno())
    os.replace(STATE_FILE + '.new', STATE_FILE)


def load_config():
    with open(CONFIG_FILE) as handle:
        return parse_config(handle.read())


def run(dry_run):
    host = socket.gethostname().split('.')[0]
    config = load_config()
    state = load_state()
    entries, cursor, problem = read_journal(state.get('cursor'))

    now = datetime.datetime.now().timestamp()
    new, detail = alerts_for(entries, config, state.setdefault('seen', {}), state.setdefault('sent', {}), now, key_names)
    if problem:
        new.append('• could not resume the journal; logins older than an hour may be unreported')
        detail.append(f'could not resume the journal: {problem}')
    if new:
        new += [f'• {error}' for error in config['errors']]
    pending = state.get('pending', []) + new
    if len(pending) > MAX_PENDING:
        dropped = len(pending) - MAX_PENDING + 1
        pending = [f'• {dropped} older alerts dropped; read /var/log/auth.log'] + pending[dropped:]

    if dry_run:
        print('\n'.join(config['errors'] + pending) or 'nothing to send')
        if detail:
            print('\n'.join(['stays on this server:', *detail]))
        return 0

    state.update(cursor=cursor, pending=pending)
    save_state(state)
    for line in detail:
        syslog.syslog(syslog.LOG_WARNING, line)

    discord_failed = False
    for text, count in chunk(header(host, pending), pending):
        lines = state['pending'][:count]
        reached = deliver(text, push_priority(lines), config['discord_user'], alert_key(host, lines))
        discord_failed = discord_failed or 'Discord' not in reached
        if not reached:
            break
        state['pending'] = state['pending'][count:]
        save_state(state)

    if discord_failed:
        webhook = env_value('DISCORD_WEBHOOK_URL')
        if webhook and now - state.get('fallback_at', 0) >= FALLBACK_EVERY_SECONDS:
            where = 'They are queued on the server' if state['pending'] else 'They reached aiku or Pushover only'
            post(webhook, {'content': f'⚠️ **{host}**: SSH login alerts cannot be delivered by direct message. '
                                      f'{where}; check syslog for aiku-ssh-alert.'})
            state['fallback_at'] = now
            save_state(state)
        return 1
    return 0


def seed(paths):
    rules = load_config()['rules']
    state = load_state()
    seen = state.setdefault('seen', {})
    logins = 0
    for path in paths:
        opener = gzip.open if path.endswith('.gz') else open
        with opener(path, 'rt', errors='replace') as handle:
            for line in handle:
                found = AUTH_LOG_LINE.match(line.rstrip('\n'))
                login = found and parse_login(found[1])
                if login:
                    judge(login, rules, seen)
                    logins += 1
    last = journal('-n', '1')
    if last:
        state['cursor'] = last[-1]['__CURSOR']
    save_state(state)
    print(f'read {logins} logins, know {sum(map(len, seen.values()))} addresses, journal starts now')
    return 0


def send_test():
    host = socket.gethostname().split('.')[0]
    config = load_config()
    for error in config['errors']:
        print(error)
    text = (f'🧪 **SSH alert test on {host}**\n'
            f'{len(config["rules"])} allow rules loaded. This is a test, nothing is wrong.')
    reached = deliver(text, 0, config['discord_user'], f'ssh-test:{host}')
    if 'aiku' in reached:
        aiku_alert(f'ssh-test:{host}', 'resolved', text)
    print('sent to ' + (', '.join(reached) or 'nothing; see syslog for aiku-ssh-alert'))
    for channel, keys in (('aiku', 'SERVER_ALERTS_TOKEN, and SERVER_ALERTS_URL or APP_DOMAIN,'),
                          ('Pushover', 'PUSHOVER_APP_TOKEN and PUSHOVER_USER_KEY')):
        if channel not in reached:
            print(f'{channel}: not configured or failed ({keys} in ' + ' or '.join(ENV_FILES) + ')')
    return 1 if config['errors'] or 'Discord' not in reached else 0


def self_test():
    config = parse_config('\n'.join([
        'discord_user 1',
        'allow SHA256:mine aiku,staging any   # deploys',
        'allow SHA256:mine * seen',
        'allow SHA256:wide * seen/24',
        'allow SHA256:db postgres 10.9.0.1',
        'allow SHA256:db postgres nonsense',
    ]))
    assert config['discord_user'] == '1' and len(config['rules']) == 4, config
    assert config['errors'] == ['config line 6 is not understood and is ignored']

    seen = {}

    def reasons(user, address, key, method='publickey'):
        return judge((method, user, address, key), config['rules'], seen)

    unknown, new, outside = 'key not allowed for this user', 'first login from this address', \
        'allowed key from an address its rule does not cover'
    assert reasons('aiku', '203.0.113.1', 'SHA256:mine') == [], 'deploy user is quiet from anywhere'
    assert reasons('alice', '203.0.113.1', 'SHA256:mine') == [new]
    assert reasons('alice', '203.0.113.1', 'SHA256:mine') == [], 'an address is reported once'
    assert reasons('alice', '203.0.113.2', 'SHA256:mine') == [new], 'exact address'
    assert reasons('root', '203.0.113.1', 'SHA256:mine') == ['root login'], 'root always alerts'
    assert reasons('root', '203.0.113.1', 'SHA256:mine') == ['root login']
    assert reasons('alice', '198.51.100.1', 'SHA256:wide') == [new]
    assert reasons('alice', '198.51.100.200', 'SHA256:wide') == [], 'same /24'
    assert reasons('postgres', '10.9.0.1', 'SHA256:db') == []
    assert reasons('postgres', '10.9.0.2', 'SHA256:db') == [outside]
    assert reasons('aiku', '10.9.0.1', 'SHA256:db') == [unknown], 'right key, wrong user'
    assert reasons('aiku', '203.0.113.1', 'SHA256:other') == [unknown]
    assert reasons('aiku', '203.0.113.1', None, 'password') == [unknown]

    line = 'Accepted publickey for root from 2001:db8::1 port 5 ssh2: ED25519 SHA256:ab+/c'
    assert parse_login(line) == ('publickey', 'root', '2001:db8::1', 'SHA256:ab+/c')
    assert parse_login('Invalid user ' + line + ' from 203.0.113.9 port 5') is None, 'text in a user name'
    stamp = '2026-01-01T10:00:00.1+08:00 box sshd[12]: '
    assert AUTH_LOG_LINE.match(stamp + line)[1] == line
    assert not AUTH_LOG_LINE.match(stamp + 'Invalid user x sshd[1]: ' + line)
    assert not AUTH_LOG_LINE.match('2026-01-01T10:00:00.1+08:00 box sudo:  a : COMMAND=grep sshd[1]: Accepted')

    owned = line.replace('SHA256:ab+/c', 'SHA256:abcdefgh+/ijk')
    found, detail = alerts_for([('t1', owned), ('t2', owned), ('t3', 'Disconnected'), ('t4', 'Accepted garbage')],
                               config, {}, {}, 0, lambda: {'SHA256:abcdefgh+/ijk': 'someone@laptop'})
    assert found == ['🚨 t1 root login, key not allowed for this user: `ro…` from `2001:db8::1`, '
                     'key `abcdefgh` of `so…@la…` (×2)', '• t4 unreadable login line'], found
    assert masked('aiku') == 'ai…'
    labelled = parse_config('label SHA256:abcdefgh+/ijk main engineer  # note')
    assert not labelled['errors'], labelled
    shown, _ = alerts_for([('t6', owned)], labelled, {}, {}, 0, lambda: {'SHA256:abcdefgh+/ijk': 'someone@laptop'})
    assert shown[0].endswith('key `abcdefgh` of main engineer'), shown
    assert 'SHA256:abcdefgh+/ijk (someone@laptop)' in detail[0], detail
    odd, _ = alerts_for([('t5', 'Accepted publickey for a from nowhere port 5 ssh2: ED25519 SHA256:wide')],
                        config, {}, {}, 0, dict)
    assert len(odd) == 1 and 'unreadable' in odd[0], 'an odd address is reported, not a crash'

    sent, anywhere = {}, parse_config('allow SHA256:mine * any')

    def sends(message, now):
        return alerts_for([('t7', message)], anywhere, {}, sent, now, dict)

    rooted = 'Accepted publickey for root from 203.0.113.1 port 5 ssh2: ED25519 SHA256:mine'
    first, _ = sends(rooted, 0)
    assert len(first) == 1 and first[0].startswith('• t7 root login:'), first
    shown, detail = sends(rooted.replace('port 5', 'port 6'), 12 * 3600 - 1)
    assert shown == [] and len(detail) == 1, 'a repeat stays in syslog only'
    assert len(sends(rooted, 12 * 3600)[0]) == 1, 'reported again after 12 hours'
    stranger = 'Accepted publickey for aiku from 203.0.113.1 port 5 ssh2: ED25519 SHA256:other'
    for different in (stranger, stranger.replace('aiku', 'alice'), stranger.replace('.113.1', '.113.2'),
                      stranger.replace('SHA256:other', 'SHA256:another')):
        shown, _ = sends(different, 12 * 3600)
        assert len(shown) == 1 and shown[0].startswith('🚨 '), different

    team = parse_config('allow SHA256:dev aiku info\nallow SHA256:lead * info')
    assert not team['errors'], team
    joined = 'Accepted publickey for aiku from 203.0.113.1 port 5 ssh2: ED25519 SHA256:dev'
    told = {}
    shown, _ = alerts_for([('t8', joined)], team, {}, told, 0, dict)
    assert shown == ['ℹ️ t8 team login: `ai…` from `203.0.113.1`, key `dev` of unknown owner'], shown
    assert alerts_for([('t9', joined)], team, {}, told, 60, dict)[0] == [], 'information repeats once in 12 hours'
    elsewhere, _ = alerts_for([('t10', joined.replace('aiku', 'postgres'))], team, {}, {}, 0, dict)
    assert elsewhere[0].startswith('🚨 '), 'an account the line does not name is still an alert'
    as_root, _ = alerts_for([('t11', joined.replace('aiku', 'root').replace('SHA256:dev', 'SHA256:lead'))],
                            team, {}, {}, 0, dict)
    assert as_root[0].startswith('• t11 root login, team login'), 'root is still an alert'
    assert header('box', shown).startswith('ℹ️ **SSH logins on box**')
    assert header('box', shown + elsewhere).startswith('🔐 **SSH alert on box**')

    midnight = datetime.datetime(2026, 1, 1, 20, 5, tzinfo=datetime.timezone.utc)
    assert stamp_of(midnight) == '02 Jan 04:05:00 MYT (20:05 UTC)'

    assert push_priority(['🚨 t1 key not allowed', 'ℹ️ t2 team login']) == 2, 'an unknown key wakes people'
    assert push_priority(['• t1 root login']) is None, 'only emergencies reach Pushover'
    assert push_priority(['ℹ️ t1 team login', 'ℹ️ t2 team login']) is None, 'team logins stay off Pushover'
    assert plain('🔐 **SSH alert on box**\n• key `abcdefgh`') == '🔐 SSH alert on box\n• key abcdefgh'
    fields = pushover_fields('🔐 **SSH alert on box**\n• one\n• two', 2, 'app', 'group')
    assert fields['title'] == '🔐 SSH alert on box' and fields['message'] == '• one\n• two', fields
    assert fields['priority'] == '2' and fields['retry'] and fields['expire'], 'an emergency needs retry and expire'
    assert 'retry' not in pushover_fields('only a title', 1, 'app', 'group'), 'retry is for emergencies only'
    assert pushover_fields('only a title', 0, 'app', 'group')['message'] == 'only a title'

    chunks = chunk('head', ['x' * 900] * 5)
    assert [count for _, count in chunks] == [2, 2, 1] and all(len(text) <= 2000 for text, _ in chunks)

    assert alert_key('box', ['🚨 t1 key not allowed', 'ℹ️ t2 team login']) == 'ssh:box'
    assert alert_key('box', ['ℹ️ t1 team login']) == 'ssh-logins:box', 'team logins keep their own alert'
    assert aiku_payload('ssh:box', 'firing', '🔐 **SSH alert on box**\n• one\n• two') == {
        'key': 'ssh:box', 'state': 'firing', 'title': '🔐 **SSH alert on box**', 'body': '• one\n• two'}
    assert len(aiku_payload('k', 'firing', 'x' * 300 + '\n' + 'y' * 5000)['title']) == AIKU_TITLE_LIMIT

    import tempfile
    module = globals()
    saved_files, saved_urlopen = ENV_FILES, urllib.request.urlopen
    sent_requests = []

    class Answer:
        def __enter__(self):
            return self

        def __exit__(self, *exception):
            return False

    urllib.request.urlopen = lambda request, timeout: sent_requests.append(request) or Answer()
    with tempfile.TemporaryDirectory() as folder:
        alerts_env, app_env = os.path.join(folder, 'alerts.env'), os.path.join(folder, 'app.env')
        with open(app_env, 'w') as handle:
            handle.write('APP_DOMAIN=app.aiku.example\nSERVER_ALERTS_TOKEN=apptok\n')
        module['ENV_FILES'] = [alerts_env, app_env]
        assert aiku_alert('ssh:box', 'firing', 'x') is True
        assert sent_requests[-1].full_url == 'https://app.aiku.example/webhooks/server-alerts'
        assert sent_requests[-1].get_header('Authorization') == 'Bearer apptok'
        with open(alerts_env, 'w') as handle:
            handle.write('SERVER_ALERTS_TOKEN=tok\nSERVER_ALERTS_URL=https://prod.example/webhooks/server-alerts\n')
        aiku_alert('ssh:box', 'resolved', 'title\nbody')
        assert sent_requests[-1].full_url == 'https://prod.example/webhooks/server-alerts', 'aiku-alerts.env comes first'
        assert sent_requests[-1].get_header('Authorization') == 'Bearer tok'
        assert json.loads(sent_requests[-1].data) == {'key': 'ssh:box', 'state': 'resolved', 'title': 'title', 'body': 'body'}
        module['ENV_FILES'] = [os.path.join(folder, 'none.env')]
        assert aiku_alert('ssh:box', 'firing', 'x') is False, 'nothing is sent without a token'
    module['ENV_FILES'], urllib.request.urlopen = saved_files, saved_urlopen

    saved = {name: module[name] for name in ('direct_message', 'aiku_alert', 'push_alert')}
    calls = []
    module['direct_message'] = lambda user, text: calls.append(('discord', user))
    module['aiku_alert'] = lambda key, state, text: calls.append(('aiku', key, state)) or True
    module['push_alert'] = lambda text, priority: calls.append(('pushover', priority)) or True
    assert deliver('x', 2, '1', 'ssh:box') == ['Discord', 'aiku', 'Pushover'], calls
    assert calls == [('discord', '1'), ('aiku', 'ssh:box', 'firing'), ('pushover', 2)], calls
    calls.clear()
    assert deliver('x', None, '1', 'ssh:box') == ['Discord', 'aiku', 'Pushover'], 'a warning stays off the phones'
    assert ('pushover', None) not in calls and ('aiku', 'ssh:box', 'firing') in calls, calls

    def broken(*arguments):
        raise RuntimeError('Discord is down')
    module['direct_message'] = broken
    assert deliver('x', 2, '1', 'ssh:box') == ['aiku', 'Pushover'], 'aiku still gets it when Discord fails'
    module['aiku_alert'] = lambda key, state, text: False
    assert deliver('x', None, '1', 'ssh:box') == ['Pushover'], 'an unconfigured aiku is not counted as reached'
    module.update(saved)

    print('all checks passed')
    return 0


def main(arguments):
    if arguments[:1] == ['--self-test']:
        return self_test()
    if arguments[:1] == ['--test']:
        return send_test()
    if arguments[:1] == ['--seed'] and len(arguments) > 1:
        return seed(arguments[1:])
    if arguments in ([], ['--dry-run']):
        syslog.openlog('aiku-ssh-alert')
        try:
            return run(dry_run=bool(arguments))
        except Exception as error:
            syslog.syslog(syslog.LOG_ERR, f'run failed, no alerts are being sent: {error!r}')
            raise
    print(__doc__)
    return 2


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
