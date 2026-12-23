# Command auditing and SSH login alerts (INI-600)

For the three Ubuntu 24.04 servers: boro, litio and helio.

| File | Installed as |
|---|---|
| `auditd.rules` | `/etc/audit/rules.d/audit.rules` |
| `ssh-alert.py` | `/usr/local/bin/aiku-ssh-alert` |
| `ssh-alert.conf.example` | `/etc/aiku-ssh-alert.conf`, filled in per server |
| `../cron/ssh-alert` | `/etc/cron.d/ssh-alert` |

- **Commands:** auditd records every program run by a session that logged in (SSH, console and cron, root included). Services started by systemd or supervisor are not recorded. The log is capped at 50 files of 200 MB (10 GB); the oldest is overwritten.
- **Alerts:** an alert in aiku's Verba Alerts feed for any root login, a key not allowed for that user, or an allowed key from an address its rule does not cover. The same login (reason, account, key, address) is sent at most once every 12 hours, root included, and syslog has every one; a key not allowed for that user is marked 🚨 and also rings Pushover. A colleague's key is quiet from the office's networks and reported once from each new network (`seen/24`); after that one report the network is trusted for that key, so act on it: a stolen key shows only there. A key allowed as `info` is reported from every address, as information, marked ℹ️. Every login, quiet or not, is in sshd's own log (`/var/log/auth.log`). The rules are explained in `ssh-alert.conf.example`. The message carries the server, time, reason, address and the first 8 characters of the key id, with the account and the key's owner cut to two letters (`aiku` shows as `ai…`; a `label` line in the config names a key's owner instead, such as `main engineer`); the full values are in that server's syslog (`grep aiku-ssh-alert /var/log/syslog`). If a server locks you out, block the address or boot rescue mode from the hosting provider's panel.

## Switching off

Stop recording at once, until auditd restarts or the server reboots:

```bash
auditctl -D
```

Stop recording for good, after the command above (never stop auditd while its rules are loaded, or the records go to the system log instead):

```bash
systemctl disable --now auditd
```

Stop the alerts:

```bash
rm /etc/cron.d/ssh-alert
```

## Order

helio first, then litio, then boro. After each server, leave auditd running for at least an hour and check **Measure** before starting the next.

## 1. Copy the files

On the Mac, from the repository, once per server (`helio`, `litio`, `boro`):

```bash
scp -r devops/audit devops/cron/ssh-alert helio:
```

All commands below run on that server as root.

## 2. Command auditing

```bash
NEEDRESTART_SUSPEND=1 DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends auditd
```

```bash
sed -i -E 's/^max_log_file *=.*/max_log_file = 200/; s/^num_logs *=.*/num_logs = 50/; s/^log_group *=.*/log_group = root/' /etc/audit/auditd.conf
```

Expect 200, `ROTATE`, 50, `root`, and no `HALT` or `SINGLE` action:

```bash
grep -E '^(log_group|max_log_file|max_log_file_action|num_logs|space_left_action|admin_space_left_action|disk_full_action|disk_error_action) ' /etc/audit/auditd.conf
```

```bash
install -m 640 /home/inikoo/audit/auditd.rules /etc/audit/rules.d/audit.rules
```

```bash
systemctl restart auditd
```

```bash
chgrp -R root /var/log/audit
```

Expect `enabled 1`, `failure 1`, `backlog_limit 16384`, `backlog_wait_time 0`:

```bash
auditctl -s
```

Expect the two `execve,execveat` rules:

```bash
auditctl -l
```

Log in again in another terminal, run `id`, then check it was recorded:

```bash
ausearch --input-logs -k cmd -ts recent -i | grep 'proctitle=id'
```

## Measure

Note the size, and again an hour later. 10 GB divided by the daily growth is the number of days kept; if that is under 30, raise `num_logs` and `systemctl restart auditd`.

```bash
du -sh /var/log/audit
```

`lost` must stay 0 or close to it:

```bash
auditctl -s
```

What fills the log:

```bash
aureport --input-logs -x --summary -ts today | head -25
```

Compare the server's `%system` CPU with the same hours before installing (every program started after this pays a small cost on each system call). Do this on litio before starting boro:

```bash
sar -u
```

```bash
sar -u -f /var/log/sysstat/sa$(date -d yesterday +%d)
```

While auditd runs, AppArmor denials are written to `/var/log/audit/audit.log` instead of the system log.

## 3. Login alerts

Set up `/etc/aiku-alerts.env` first (section 4): the alerts go to aiku and Pushover with its keys.

```bash
install -m 755 /home/inikoo/audit/ssh-alert.py /usr/local/bin/aiku-ssh-alert
```

```bash
install -m 600 /home/inikoo/audit/ssh-alert.conf.example /etc/aiku-ssh-alert.conf
```

Replace the example lines with this server's `label` and `allow` lines:

```bash
nano /etc/aiku-ssh-alert.conf
```

```bash
/usr/local/bin/aiku-ssh-alert --self-test
```

Sends one real alert to aiku, resolved at once, and one Pushover notification:

```bash
/usr/local/bin/aiku-ssh-alert --test
```

Learns the addresses in the last weeks of logins, so they are not reported as new. Anything already in those logs is trusted from now on:

```bash
/usr/local/bin/aiku-ssh-alert --seed /var/log/auth.log*
```

Expect `nothing to send`, or only logins made since the previous command:

```bash
/usr/local/bin/aiku-ssh-alert --dry-run
```

```bash
install -m 644 /home/inikoo/ssh-alert /etc/cron.d/ssh-alert
```

After any later edit of the config, run `--dry-run`: it lists lines it does not understand.

If a report of a new network was not a colleague, remove the key from `authorized_keys` and its `allow` lines from the config: the network stays learned for that key in `/var/lib/aiku-ssh-alert/state.json`.

## 4. aiku and Pushover (INI-624, INI-626)

Every server alert is raised in aiku's Verba Alerts feed through the server-alerts webhook, and the emergencies also go to the Pushover app, which runs outside our servers, rings when aiku is down and can ring through Do Not Disturb. The SSH alert, the disk alert and the backup alert all read the same lines, on every server:

```bash
nano /etc/aiku-alerts.env
```

```
SERVER_ALERTS_TOKEN=SERVER_ALERTS_TOKEN from the production .env
SERVER_ALERTS_URL=https://<production domain>/webhooks/server-alerts
PUSHOVER_APP_TOKEN=the aiku servers application's API token
PUSHOVER_USER_KEY=the delivery group key
PUSHOVER_RETRY=60
PUSHOVER_EXPIRE=3600
```

```bash
chmod 600 /etc/aiku-alerts.env
```

Without SERVER_ALERTS_TOKEN an alert reaches only syslog and a cron mail to root; on boro and litio the token and APP_DOMAIN in the app's .env are used when these lines are missing, but helio's .env is staging's, so it needs both lines. Without the two Pushover keys nothing is sent to Pushover. An unknown key, a full disk or a failed backup is an emergency (priority 2): it repeats every `PUSHOVER_RETRY` seconds until someone acknowledges it, for at most `PUSHOVER_EXPIRE` seconds (Pushover's limits: 30 and 10800). A root login or a first login from a new address is high priority (1), team logins and tests normal (0).

On each phone: the Pushover app's Critical Alerts on iPhone; on Android, Do Not Disturb access and "Override Do not disturb" on its emergency channel.

Test each once; each raises one alert in aiku and resolves it, and sends one message to Pushover:

```bash
/usr/local/bin/aiku-ssh-alert --test
/usr/local/bin/aiku-disk-alert --test
/usr/local/bin/aiku-db-backup --test
```

Discord, where these alerts went first, is closed (INI-626). On a server set up before then, remove the `DISCORD_*` lines from `/etc/aiku-alerts.env`, the `discord_user` line from `/etc/aiku-ssh-alert.conf` (otherwise every SSH alert reports it as not understood) and any `AIKU_BACKUP_ENV_FILE` or `DISK_ALERT_ROLE` line from the files in `/etc/cron.d`, then reinstall the scripts and the smartd hook and run the tests above.

## Login notice

Tells whoever opens a session that they are being recorded. `pam_motd` shows it on interactive logins; deploys and tunnels do not see it. Remove the file to take it away.

```bash
echo 'Logins and commands on this server are recorded and monitored.' > /etc/motd
```

## 4. Live test

On the Mac, make a throwaway key and show its public half:

```bash
ssh-keygen -t ed25519 -N '' -C alert-test -f ~/.ssh/alert-test
```

```bash
cat ~/.ssh/alert-test.pub
```

On the server, add that line with `restrict,command="/bin/true" ` in front of it (the account has sudo; this key may only log in and run nothing else):

```bash
nano /home/inikoo/.ssh/authorized_keys
```

On the Mac (`helio`, `litio` or `boro`):

```bash
ssh -i ~/.ssh/alert-test -o IdentitiesOnly=yes -o IdentityAgent=none helio true
```

A direct message saying `key not allowed for this user` arrives within a minute (repeating the same login within 12 hours sends nothing). If it does not:

```bash
grep -E 'aiku-ssh-alert|ssh-alert' /var/log/syslog | tail
```

Then remove the line from `authorized_keys` on the server, and the key from the Mac:

```bash
rm ~/.ssh/alert-test ~/.ssh/alert-test.pub
```

## Reading the record

Keep `--input-logs`: without it, `ausearch` and `aureport` run from a script or a pipe read that input instead of the log, and find nothing.

Everything a user ran today, whatever they switched to with `sudo`:

```bash
ausearch --input-logs -k cmd -ul "$(id -u inikoo)" -ts today -i
```

One login session (`ses=` in any record):

```bash
ausearch --input-logs -k cmd --session 1234 -i
```

Older days take a start date in the server's own date format and clock (the servers are in different time zones): `-ts 11/28/2026`.

### Which person was it

Several people can log in to the same account, so the record names the account, not the person. To get from a session to a key, find the `pid=` of the session's `sshd` record:

```bash
ausearch --input-logs --session 1234 -m USER_START -i | grep exe=/usr/sbin/sshd
```

The login line written by that process names the key's fingerprint:

```bash
zgrep -h 'sshd\[PID\]: Accepted ' /var/log/auth.log*
```

and the fingerprint names its owner:

```bash
ssh-keygen -lf /home/ACCOUNT/.ssh/authorized_keys
```

`auth.log` keeps about five weeks, so older sessions can no longer be tied to a key.
