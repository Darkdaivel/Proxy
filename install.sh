#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
[[ $EUID == 0 ]] || { echo 'Run sudo bash install.sh'; exit 1; }
if [[ -e /etc/squid/squid.conf || -e /opt/coreline ]] || id coreline &>/dev/null; then
 echo "Use a fresh Ubuntu VM without existing Squid or Coreline."; exit 1
fi
apt-get update
apt-get install -y mysql-server php-cli php-mysql squid openssl
systemctl enable --now mysql
systemctl stop squid
cp /etc/squid/squid.conf /etc/squid/squid.conf.original
password=$(openssl rand -hex 24)
admin=$(openssl rand -hex 12)
mysql <<SQL
CREATE DATABASE coreline;
CREATE USER 'coreline'@'localhost' IDENTIFIED BY '$password';
CREATE TABLE coreline.rules (kind ENUM('block','client') NOT NULL, entry VARCHAR(253) CHARACTER SET ascii NOT NULL, PRIMARY KEY(kind,entry));
GRANT SELECT,INSERT,DELETE ON coreline.rules TO 'coreline'@'localhost';
SQL
useradd --system --no-create-home --shell /usr/sbin/nologin --user-group coreline
install -d /opt/coreline/public
install -m644 common.php sync.php /opt/coreline/
install -m644 public/{index.php,style.css} /opt/coreline/public/
install -m640 -g coreline /dev/null /opt/coreline/settings.php
hash=$(printf '%s' "$admin" | php -r 'echo password_hash(stream_get_contents(STDIN),PASSWORD_DEFAULT);')
cat >/opt/coreline/settings.php <<PHP
<?php return ['dsn'=>'mysql:host=localhost;dbname=coreline;charset=utf8mb4','user'=>'coreline','pass'=>'$password','hash'=>'$hash'];
PHP
echo "Save your admin password now: $admin"
echo 'http_access deny all' >/etc/squid/coreline.rules
chmod 644 /etc/squid/coreline.rules
install -m644 squid.conf /etc/squid/squid.conf
squid -k parse
systemctl enable --now squid
cat >/etc/systemd/system/coreline.service <<'UNIT'
[Unit]
Description=Coreline local admin
After=mysql.service
[Service]
User=coreline
WorkingDirectory=/opt/coreline
ExecStart=/usr/bin/php -d display_errors=0 -S 127.0.0.1:8080 -t public
Restart=on-failure
NoNewPrivileges=yes
PrivateTmp=yes
[Install]
WantedBy=multi-user.target
UNIT
cat >/etc/systemd/system/coreline-sync.service <<'UNIT'
[Unit]
Description=Apply Coreline rules
After=mysql.service squid.service
[Service]
Type=oneshot
ExecStart=/usr/bin/php /opt/coreline/sync.php
UNIT
cat >/etc/systemd/system/coreline-sync.timer <<'UNIT'
[Timer]
OnBootSec=5s
OnUnitInactiveSec=5s
AccuracySec=1s
[Install]
WantedBy=timers.target
UNIT
systemctl daemon-reload
systemctl enable --now coreline.service coreline-sync.timer
echo 'Open http://127.0.0.1:8080 on this machine.'
