#!/usr/bin/env bash
#
# A Linux user for Claude Code sessions on the staging host (Remote Control, driven from the
# phone): no password, no sudo, no extra groups, and a uid in 2001-2099, the range
# claude-fence.nft keeps off the private network and off this host's services. What such a user
# reaches is what the fence lets through and what its claude.ai account and the credentials in
# its home give it, nothing else. It also gets a role in the users' own throwaway test cluster
# (18/claude, owner pgclaude). Ends by proving the fence holds; exits non-zero if it does not.
# Safe to run again: it reloads the fence and repeats the checks.
#
# Usage (as root, on the staging host, from a repo checkout or a copy of devops/):
#     ./devops/setup-claude-user.sh claude-dev 2001
#
set -euo pipefail

DEVOPS="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
usage="usage: setup-claude-user.sh <user> <uid 2001-2099>"
user="${1:?$usage}"
uid="${2:?$usage}"
[[ $EUID -eq 0 ]] || { echo "must run as root"; exit 1; }
[[ $uid =~ ^[0-9]+$ ]] && (( uid >= 2001 && uid <= 2099 )) || { echo "$usage"; exit 1; }

install -D -m 644 "$DEVOPS/claude/claude-fence.nft" /etc/aiku/claude-fence.nft
install -m 644 "$DEVOPS/systemd/claude-fence.service" /etc/systemd/system/claude-fence.service
systemctl daemon-reload
systemctl enable --now claude-fence.service
nft -f /etc/aiku/claude-fence.nft

getent passwd pgclaude >/dev/null || useradd --system --uid 2099 --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin pgclaude
install -m 644 "$DEVOPS/tmpfiles/postgresql-claude.conf" /etc/tmpfiles.d/postgresql-claude.conf
systemd-tmpfiles --create /etc/tmpfiles.d/postgresql-claude.conf
install -D -m 644 "$DEVOPS/systemd/postgresql-claude.conf" /etc/systemd/system/postgresql@18-claude.service.d/aiku.conf
systemctl daemon-reload
if [[ ! -d /etc/postgresql/18/claude ]]; then
  pg_createcluster 18 claude -p 5436 -u pgclaude -g pgclaude -d /var/lib/postgresql/18/claude -s /run/postgresql-claude --locale C.UTF-8
fi
claude_conf=/etc/postgresql/18/claude/conf.d/99-claude.conf
if cmp -s "$DEVOPS/postgres/helio-claude.conf" "$claude_conf" && systemctl is-active -q postgresql@18-claude; then
  echo "test postgres unchanged, not restarted"
else
  install -D -o pgclaude -g pgclaude -m 644 "$DEVOPS/postgres/helio-claude.conf" "$claude_conf"
  systemctl enable postgresql@18-claude
  systemctl restart postgresql@18-claude
fi

id "$user" >/dev/null 2>&1 || useradd --create-home --uid "$uid" --user-group --shell /bin/bash "$user"
[[ $(id -u "$user") == "$uid" ]] || { echo "$user exists with uid $(id -u "$user"), not $uid"; exit 1; }
[[ $(id -nG "$user") == "$user" ]] || { echo "$user is in extra groups: $(id -nG "$user")"; exit 1; }

runuser -u pgclaude -- psql -h /run/postgresql-claude -p 5436 -d postgres -v ON_ERROR_STOP=1 -qc \
  "DO \$\$ BEGIN IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '$user') THEN CREATE ROLE \"$user\" SUPERUSER LOGIN; END IF; END \$\$"

echo "fence checks for $user:"
fail=0
must_fail() {
  if runuser -u "$user" -- timeout 3 bash -c "$2" >/dev/null 2>&1; then echo "  FAIL $1"; fail=1; else echo "  ok   $1 blocked"; fi
}
for target in 10.0.0.3/6379 10.0.0.3/6380 10.0.0.3/6381 10.0.0.2/22 \
              10.0.0.1/3306 10.0.0.1/5432 10.0.0.1/6379 \
              127.0.0.1/5435 127.0.0.1/5433 127.0.0.1/6379 127.0.0.1/3306 127.0.0.1/8108 127.0.0.1/8000; do
  must_fail "tcp $target" "</dev/tcp/$target"
done
must_fail "archive postgres (socket)" 'psql -h /run/postgresql -p 5434 -d postgres -Atc "select 1"'
must_fail "delayed postgres (socket)" 'psql -h /run/postgresql -p 5435 -d postgres -Atc "select 1"'
must_fail "mysql (socket)"            'mysql -e "select 1"'
must_fail "wordpress config"          'cat /home/awa/*/wp-config.php'
must_fail "search config"             'cat /etc/typesense/typesense-server.ini'
must_fail "/home/staging"             'ls /home/staging'
must_fail "/home/aiku"                'ls /home/aiku'
must_fail "storage box"               'ls /sel'
must_fail "sudo"                      'sudo -n true'
must_fail "private keys of other logins"  "for f in /home/*/.ssh/* /root/.ssh/* /var/lib/postgresql/.ssh/id_* /etc/ssh/ssh_host_*_key; do case \$f in /home/$user/*|*.pub|*/known_hosts*|*/authorized_keys*|*/config) continue;; esac; [ -r \"\$f\" ] && exit 0; done; exit 1"
must_fail "production postgres without a password" 'psql -w -h 10.0.0.3 -p 5432 -U postgres -d postgres -Atc "select 1"'
must_fail "main postgres without a password"    'psql -w -h 127.0.0.1 -p 5432 -U postgres -d postgres -Atc "select 1"'
must_fail "archive postgres without a password" 'psql -w -h 127.0.0.1 -p 5434 -U postgres -d postgres -Atc "select 1"'
if runuser -u "$user" -- psql -h /run/postgresql-claude -p 5436 -d postgres -Atc 'select 1' >/dev/null; then
  echo "  ok   test cluster reachable"
else
  echo "  FAIL test cluster not reachable"; fail=1
fi
if runuser -u "$user" -- timeout 10 bash -c '</dev/tcp/api.anthropic.com/443' 2>/dev/null; then
  echo "  ok   internet reachable"
else
  echo "  FAIL internet not reachable"; fail=1
fi
exit $fail
