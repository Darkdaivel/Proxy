# Coreline Proxy Manager • Lab edition

Use a fresh Ubuntu 24.04 VM with systemd, sudo, internet access and a private LAN adapter. Take a VM snapshot first. Reserve the server and client IPs in DHCP. Use only on a network you administer. This is a local, single-admin lab tool. Keep TCP 3128 limited to the lab LAN using your firewall. Never publish it to the internet.

## Install

Extract the ZIP. In the coreline directory run:

    sudo bash install.sh

Save the generated password when printed. The installer installs MySQL, PHP CLI and Squid, creates a database and service account, replaces the newly installed default Squid configuration (backup in /etc/squid/squid.conf.original), and enables systemd services. It stops if Squid is already configured. The installer is intended for a clean VM and is not repeatable after a partial installation. Restore the snapshot to start over.

## Open the dashboard

On Ubuntu open http://127.0.0.1:8080. For a headless VM with SSH enabled, run this in Windows PowerShell, replacing the username and IP:

    ssh -N -L 8080:127.0.0.1:8080 ashif@192.168.1.10

Leave that window open. On Windows visit http://127.0.0.1:8080. Keep the PHP development server bound to localhost. Session idle timeout is 30 minutes.

## Try a block

1. Use ipconfig on Windows. Add the client's private IPv4 address under Approved clients. Without an approved IP all clients are denied.
2. Add example.com under Blocked domains. Wait about 6 seconds and refresh status. Look for In sync. This means the service accepted the configuration. Verify behavior with the tests below.
3. In Windows Settings > Network & Internet > Proxy > Manual proxy setup enter the Ubuntu LAN IP and port 3128. If UFW is active, allow only the test client, for example sudo ufw allow from 192.168.1.20 to any port 3128 proto tcp.
4. In PowerShell run these commands using your server IP. Expect 403 for the first two and a successful tunnel for the third if upstream internet and DNS are working.

       curl.exe -I -x http://192.168.1.10:3128 http://example.com
       curl.exe -I -x http://192.168.1.10:3128 https://www.example.com
       curl.exe -I -x http://192.168.1.10:3128 https://www.wikipedia.org

5. Click Unblock, wait for sync and retry in a new connection. Revoke the client's IP and verify that all three requests are denied. Disable the Windows manual proxy after the lab.

## Diagnostics

    sudo systemctl status coreline squid coreline-sync.timer
    sudo journalctl -u coreline-sync -n 40
    sudo squid -k parse
    sudo tail -f /var/log/squid/access.log

Squid logs can contain personal browsing information. Restrict access and follow your local retention policy. If sync fails, check the journal and remove the most recent rule. Previously applied policy may remain active. To stop the lab:

    sudo systemctl disable --now coreline-sync.timer coreline.service
    sudo systemctl stop coreline-sync.service
    sudo systemctl disable --now squid

## Scope

Only explicit HTTP proxy traffic on destination ports 80 and 443 is supported. CONNECT is limited to 443. Domain rules include subdomains. Enter ASCII hostnames, one at a time. Avoid redundant subdomains. There is no TLS interception, URL path filtering or network-wide enforcement. Direct connections, alternate domains, IP literals and applications ignoring proxy settings may bypass domain rules. Existing tunnels can persist. IP approval assumes one client per IP. No per-user proxy login, bandwidth limits, scheduling or live analytics are included.
