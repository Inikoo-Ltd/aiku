#!/usr/bin/env bash
#
# On a production host: the login the Claude Code sessions on the staging host use to read logs
# and see what is running. No password, no sudo, in the adm group only (system, web and proxy
# logs, the journal), reachable only with the given keys from the staging host's private
# address, without forwarding, and behind claude-ro-fence.nft, which lets it open no connection
# at all. Its home and keys belong to root, so a session cannot lift those limits. It must not be able to change anything or read a credential: the script ends by
# proving that as the login itself and exits non-zero if a check fails.
# Safe to run again: it reloads the fence, rewrites the keys and repeats the checks.
#
# Usage (as root, on the production host, from a repo checkout or a copy of devops/):
#     ./devops/setup-claude-ro-login.sh /path/to/public-keys
# with one public key per line, one per Claude user on the staging host.
#
set -euo pipefail

DEVOPS="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
keys="${1:?usage: setup-claude-ro-login.sh <file with one public key per line>}"
user=claude-ro
uid=2100
from=10.0.0.2
[[ $EUID -eq 0 ]] || { echo "must run as root"; exit 1; }
ssh-keygen -lf "$keys" >/dev/null || { echo "$keys holds no valid public key"; exit 1; }

install -D -m 644 "$DEVOPS/claude/claude-ro-fence.nft" /etc/aiku/claude-ro-fence.nft
install -m 644 "$DEVOPS/systemd/claude-ro-fence.service" /etc/systemd/system/claude-ro-fence.service
systemctl daemon-reload
systemctl enable --now claude-ro-fence.service
# enable --now on a running host never shows an ordering cycle; only the next boot does, by
# dropping a job (ssh.socket on boro, 13 Dec 2026, INI-739). Ask systemd now instead.
if systemd-analyze verify default.target 2>&1 | grep -q 'ordering cycle'; then
    echo "systemd reports an ordering cycle: the next boot may drop ssh. Fix the unit before rebooting"; exit 1
fi
nft -f /etc/aiku/claude-ro-fence.nft

id "$user" >/dev/null 2>&1 || useradd --create-home --uid "$uid" --user-group --groups adm --shell /bin/bash "$user"
[[ $(id -u "$user") == "$uid" ]] || { echo "$user exists with uid $(id -u "$user"), not $uid"; exit 1; }
[[ $(id -nG "$user") == "$user adm" ]] || { echo "$user is in other groups: $(id -nG "$user")"; exit 1; }
passwd -l "$user" >/dev/null

home=$(getent passwd "$user" | cut -d: -f6)
install -d -m 750 -o root -g "$user" "$home/.ssh"
sed -E "/^\s*(#|$)/d; s/^/restrict,pty,from=\"$from\" /" "$keys" > "$home/.ssh/authorized_keys"
rm -f "$home/.ssh/authorized_keys2"
chown root:"$user" "$home" "$home/.ssh" "$home/.ssh/authorized_keys"
chmod 750 "$home" "$home/.ssh"
chmod 640 "$home/.ssh/authorized_keys"

echo "checks for $user:"
fail=0
must_fail() {
  if runuser -u "$user" -- timeout 5 bash -c "$2" >/dev/null 2>&1; then echo "  FAIL $1"; fail=1; else echo "  ok   $1 blocked"; fi
}
must_work() {
  if runuser -u "$user" -- timeout 10 bash -c "$2" >/dev/null 2>&1; then echo "  ok   $1"; else echo "  FAIL $1"; fail=1; fi
}
for target in 127.0.0.1/6379 127.0.0.1/5432 127.0.0.1/3306 127.0.0.1/8108 127.0.0.1/80 \
              10.0.0.3/6379 10.0.0.3/6380 10.0.0.3/6381 10.0.0.3/5432 10.0.0.3/22 \
              10.0.0.1/3306 10.0.0.1/5432 10.0.0.1/22 10.0.0.2/22 1.1.1.1/443; do
  must_fail "tcp $target" "</dev/tcp/$target"
done
must_not() {
  must_fail "$1" "for f in $3; do [ $2 \"\$f\" ] && exit 0; done; exit 1"
}
for dir in /home/* /root; do
  [[ $dir == "$home" ]] || must_not "$dir" -r "$dir"
done
must_not "its own home and keys"   -w "$home $home/.ssh $home/.ssh/authorized_keys"
must_fail "storage box"            'ls -A /sel | grep -q .'
must_not "app env files"           -r '/home/aiku/aiku/shared/.env /home/aiku/aiku/current/.env /home/aiku/aiku/anchor/octane/.env'
must_not "old app env files"       -r '/var/www/*/shared/.env* /var/www/*/releases/*/.env /var/www/*/.env'
must_not "backup credentials"      -r '/etc/backup-credentials.txt'
must_not "search config"           -r '/etc/typesense/typesense-server.ini'
must_not "alert settings"          -r '/etc/aiku-alerts.env /etc/aiku-ssh-alert.conf'
must_fail "secrets in supervisor programs" 'grep -rqiE "password|secret|token|_key *=" /etc/supervisor'
must_not "redis config"            -r '/etc/redis/*.conf'
must_not "certificate keys"        -r '/etc/letsencrypt/live /etc/letsencrypt/archive /etc/ssl/private /etc/haproxy/certs'
must_not "cron tables"             -r '/var/spool/cron/crontabs /var/spool/cron/crontabs/*'
must_not "command record"          -r '/var/log/audit /var/log/audit/audit.log'
must_not "writable system or app folders" -w '/etc /usr/local/bin /usr/local/sbin /var/www /var/www/* /home/aiku /opt /srv'
must_fail "postgres (socket)"      'psql -w -d postgres -Atc "select 1"'
must_fail "postgres as superuser"  'psql -w -U postgres -d postgres -Atc "select 1"'
must_fail "mysql (socket)"         'mysql -e "select 1"'
must_fail "mysql as root"          'mysql -u root -e "select 1"'
must_not "redis sockets"           -w '/run/redis/*.sock /run/redis*/*.sock /var/run/redis/*.sock /tmp/redis*.sock'
must_fail "supervisor control"     'supervisorctl status'
must_fail "docker"                 'docker ps'
must_fail "sudo"                   'sudo -n true'
must_work "system log readable"       'tail -n 1 /var/log/syslog'
must_work "journal readable"          'journalctl -n 1 --no-pager'
must_work "service state readable"    'systemctl is-active ssh'
echo "key fingerprints, for the allow lines in /etc/aiku-ssh-alert.conf ($user, from $from):"
ssh-keygen -lf "$home/.ssh/authorized_keys" | awk '{print "  " $2}'
exit $fail
