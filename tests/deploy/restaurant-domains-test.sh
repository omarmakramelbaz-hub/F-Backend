#!/usr/bin/env bash
# deploy/restaurant-domains.sh against a real Apache, with DNS, the certificate company and the site's answers played here.
set -euo pipefail
here=$(cd "$(dirname "$0")/../.." && pwd)
# Not in /tmp: Apache has one of its own.
T=$(mktemp -d /srv/domains.XXXXXX); chmod 755 "$T"
trap 'echo "stopped at line $LINENO"; apache2ctl -t; journalctl -u apache2 -n 15 --no-pager; cat "$T"/report.log "$T"/certbot.log 2>/dev/null' ERR
mkdir -p "$T"/{site/public/dashboard,site/storage/restaurants/_domains,acme/.well-known/acme-challenge,certs,dns,state,sites}
cp "$here/.htaccess" "$T/site/"; cp "$here/public/.htaccess" "$T/site/public/"
echo '<?php echo 1;' > "$T/site/public/index.php"
echo HOMEFILE > "$T/site/public/links.html"; echo SHARED > "$T/site/public/dashboard/shared.js"
echo 'SetHandler "proxy:unix:/nonexistent.sock|fcgi://x"' > "$T/main.conf"
cat > "$T/dig" <<S
#!/bin/bash
[ -e "$T/dns/down" ] && exit 9
cat "$T/dns/\$5.\$4" 2>/dev/null; exit 0
S
cat > "$T/certbot" <<S
#!/bin/bash
echo "\$*" >> "$T/certbot.log"
[ -e "$T/dns/refuse" ] && exit 1
name=\$(sed -E 's/.*--cert-name ([^ ]+).*/\1/' <<<"\$*")
if [ "\$1" = delete ]; then rm -rf "$T/certs/\$name"; exit 0; fi
# As the certificate company does: the check file must really open over http.
host=\${name#restaurant-}; echo proof > "$T/acme/.well-known/acme-challenge/t1"
[ "\$(curl -s -H "Host: \$host" http://127.0.0.1:80/.well-known/acme-challenge/t1)" = proof ] || exit 1
mkdir -p "$T/certs/\$name"
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=\$host" -keyout "$T/certs/\$name/privkey.pem" -out "$T/certs/\$name/fullchain.pem" 2>/dev/null
S
cat > "$T/report" <<S
#!/bin/bash
echo "\$1 \$2" >> "$T/report.log"
S
chmod +x "$T"/{dig,certbot,report}
a2enmod -q rewrite headers ssl setenvif proxy proxy_fcgi deflate >/dev/null
sed -i 's/^Listen .*//' /etc/apache2/ports.conf; printf 'Listen 80\nListen 443\n' > /etc/apache2/ports.conf
rm -f /etc/apache2/sites-enabled/*
cat > /etc/apache2/conf-enabled/zz-domains.conf <<S
ServerName fallback.test
<Directory "$T/site">
AllowOverride All
Require all granted
</Directory>
<VirtualHost *:80>
  ServerName main.test
  DocumentRoot $T/site
</VirtualHost>
IncludeOptional $T/sites/*.conf
S
printf '#!/bin/bash\nexec apache2ctl "$@"\n' > "$T/httpd"; chmod +x "$T/httpd"
service apache2 stop; sleep 1; service apache2 start
export SITE=$T/site IP=192.0.2.10 LISTEN='*' SITES=$T/sites MAIN=$T/main.conf ACME=$T/acme CERTS=$T/certs STATE=$T/state \
    HTTPD=$T/httpd CERTBOT=$T/certbot DIG=$T/dig REPORT=$T/report SETTLE=1
run() { bash "$here/deploy/restaurant-domains.sh"; sleep 1; }
last() { tail -1 "$T/report.log" 2>/dev/null; }
is() { [ "$1" = "$2" ] || { echo "line ${BASH_LINENO[0]}: expected «$2», got «$1»"; cat "$T"/report.log "$T"/certbot.log 2>/dev/null; exit 1; }; }
no() { if "$@"; then echo "line ${BASH_LINENO[0]}: should not be: $*"; exit 1; fi; }
get() { curl -sk --resolve "$1:443:127.0.0.1" "https://$1$2"; }
code() { curl -sk -o /dev/null -w '%{http_code} %{redirect_url}' --resolve "$1:443:127.0.0.1" --resolve "$1:80:127.0.0.1" "$2"; }
N=$T/site/storage/restaurants/_domains

echo 'rabc 0011' > "$N/one.com"; echo x > "$N/faskhansta.com"; echo x > "$N/Bad;name"
run; is "$(last)" 'one.com dns'; is "$(ls "$T/sites")" ''
echo 192.0.2.10 > "$T/dns/one.com.A"; echo 2001:db8::1 > "$T/dns/one.com.AAAA"
run; is "$(last)" 'one.com ipv6'
rm "$T/dns/one.com.AAAA"; touch "$T/dns/refuse"
run; is "$(last)" 'one.com certificate'
tries=$(wc -l < "$T/certbot.log"); rm "$T/dns/refuse"; run; is "$(wc -l < "$T/certbot.log")" "$tries"   # waits before asking again
RETRY=0 run; is "$(last)" 'one.com ready'
is "$(get one.com /dashboard/shared.js)" SHARED
[ "$(get one.com /links.html)" != HOMEFILE ] || { echo "Fasakhansta's own page opened on a restaurant's domain"; exit 1; }
is "$(curl -s -H 'Host: main.test' http://127.0.0.1/links.html)" HOMEFILE
is "$(code one.com http://one.com/m/a%20b?x=1)" '301 https://one.com/m/a%20b?x=1'
# www added to DNS later joins at the hourly look; a certificate refused then leaves the site as it was.
echo 192.0.2.10 > "$T/dns/www.one.com.A"; run; no grep -q ServerAlias "$T/sites/one.com.conf"
touch "$T/dns/refuse"; RECHECK=0 run; no grep -q ServerAlias "$T/sites/one.com.conf"; is "$(get one.com /dashboard/shared.js)" SHARED
rm "$T/dns/refuse"; RECHECK=0 RETRY=0 run; grep -q 'ServerAlias www.one.com' "$T/sites/one.com.conf"; is "$(last)" 'one.com ready'
is "$(code www.one.com https://www.one.com/shop)" '301 https://one.com/shop'
# DNS that does not answer changes nothing; one that points elsewhere is told.
touch "$T/dns/down"; RECHECK=0 run; is "$(last)" 'one.com ready'; rm "$T/dns/down"
echo 192.0.2.99 > "$T/dns/one.com.A"; RECHECK=0 run; is "$(last)" 'one.com dns'
echo 192.0.2.10 > "$T/dns/one.com.A"; run; is "$(last)" 'one.com ready'
# Taken off and put back within a minute: told again.
lines=$(wc -l < "$T/report.log"); echo 'rabc 0022' > "$N/one.com"; run; is "$(wc -l < "$T/report.log")" $((lines + 1))
# A site the web server refuses never stays, and the working one keeps working.
echo 'rdef 0033' > "$N/two.com"; echo 192.0.2.10 > "$T/dns/two.com.A"
printf '#!/bin/bash\n[ "$1" = -t ] && exit 1\nexec apache2ctl "$@"\n' > "$T/httpd"; run
is "$(last)" 'two.com server'; [ ! -e "$T/sites/two.com.conf" ]; is "$(get one.com /dashboard/shared.js)" SHARED
printf '#!/bin/bash\nexec apache2ctl "$@"\n' > "$T/httpd"
RETRY=0 run; is "$(last)" 'two.com ready'
rm "$N/one.com"; run; for left in sites/one.com.conf certs/restaurant-one.com state/one.com.told; do no test -e "$T/$left"; done
is "$(get two.com /dashboard/shared.js)" SHARED
rm -rf "$N"; run; [ -e "$T/sites/two.com.conf" ]   # a missing folder is a fault, not «remove them all»
echo 'domains: all checks passed'
