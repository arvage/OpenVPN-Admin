#!/bin/bash
# Prepares the server for Active Directory / Entra ID sign-in. Run once, as root.
# Safe to run again. Restarting OpenVPN disconnects everyone who is connected.
set -e
if [ "$EUID" -ne 0 ]; then echo "Please run as root: sudo $0"; exit 1; fi

conf=/etc/openvpn/server.conf
[ -f "$conf" ] || { echo "$conf not found"; exit 1; }

version=$(openvpn --version | head -1 | grep -oE '[0-9]+\.[0-9]+' | head -1)
if [ "$(printf '%s\n2.6\n' "$version" | sort -V | head -1)" != "2.6" ]; then
  echo "OpenVPN 2.6 or later is required (found $version)."; exit 1
fi

php -m | grep -qi '^ldap$' || { apt-get update -q; apt-get install -y -q php-ldap; systemctl restart apache2; }

# Each waiting sign-in is one background process. The packaged limit is 10.
mkdir -p /etc/systemd/system/openvpn@server.service.d
printf '[Service]\nTasksMax=64\n' > /etc/systemd/system/openvpn@server.service.d/openvpn-admin.conf
systemctl daemon-reload

# A session token lets clients renegotiate and reconnect for 12 hours without a
# new sign-in. external-auth keeps calling login.sh, so disabled users are refused.
if ! grep -q '^auth-gen-token' "$conf"; then
  cp -p "$conf" "$conf.bak-$(date +%Y%m%d-%H%M%S)"
  printf '\n# Directory sign-in: session tokens valid for 12 hours\nauth-gen-token 43200 external-auth\n' >> "$conf"
fi

read -r -p "Restart OpenVPN now? Connected users will be disconnected. [y/N] " answer
if [[ "$answer" =~ ^[Yy]$ ]]; then
  systemctl restart openvpn@server && echo "OpenVPN restarted."
else
  echo "Restart later with: sudo systemctl restart openvpn@server"
fi
