#!/usr/bin/env bash
# Connects the domains of the restaurants hosted on the main site: a certificate and a web server site for each.
# Installed as /usr/local/sbin/restaurant-domains (owned by root) and run every minute from /etc/cron.d.
# The site keeps one file for each domain in storage/restaurants/_domains; only their names are used here, checked
# again, and only this job's own sites and certificates are ever changed.
set -uo pipefail
export PATH=/usr/sbin:/usr/bin:/sbin:/bin LC_ALL=C

SITE=${SITE:-/home/fasakha/public_html}
IP=${IP:-187.127.92.124}
LISTEN=${LISTEN:-$IP}
SITES=${SITES:-/etc/apache2/conf.d/includes/restaurant-domains}
MAIN=${MAIN:-/etc/apache2/conf.d/includes/faskhansta-domain.conf}
ACME=${ACME:-/var/lib/faskhansta-domain/acme}
CERTS=${CERTS:-/etc/letsencrypt/live}
STATE=${STATE:-/var/lib/restaurant-domains}
HTTPD=${HTTPD:-/usr/sbin/httpd}
CERTBOT=${CERTBOT:-/usr/bin/certbot}
DIG=${DIG:-/usr/bin/dig}
REPORT=${REPORT:-runuser -u fasakha -- /opt/cpanel/ea-php82/root/usr/bin/php $SITE/artisan restaurants:domain}
RETRY=${RETRY:-900}
RECHECK=${RECHECK:-3600}

NAMES=$SITE/storage/restaurants/_domains
[ -d "$NAMES" ] || exit 0
mkdir -p "$SITES" "$STATE"
exec 9>"$STATE/.lock"
flock -n 9 || exit 0
now=$(date +%s)

valid() {
    [ ${#1} -le 190 ] && [[ $1 =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$ ]] || return 1
    case ".$1" in *.faskhansta.com|*.fasakhaninja.com|*.hstgr.cloud) return 1;; esac
}
age() { [ -e "$1" ] && echo $((now - $(stat -c %Y "$1"))) || echo 999999999; }
# Prints the addresses, or fails when DNS itself did not answer.
address() { local all; all=$("$DIG" +short +time=3 +tries=2 "$1" "$2" @1.1.1.1 2>/dev/null) || return 1; grep -E "$3" <<<"$all" | sort -u; return 0; }

# A wrong setting never stays: the one before it comes back.
apply() {
    if "$HTTPD" -t >/dev/null 2>&1; then "$HTTPD" -k graceful; return $?; fi
    return 1
}

write_site() {
    local host=$1 www=$2 secure=$3 file=$SITES/$1.conf handler
    handler=$(grep -m1 -oE 'proxy:unix:[^"[:space:]]+' "$MAIN") || return 1
    [ -e "$file" ] && cp -p "$file" "$STATE/$host.before" || rm -f "$STATE/$host.before"
    {
        echo "# Written by restaurant-domains; do not edit."
        echo "<VirtualHost $LISTEN:80>"
        echo "  ServerName $host"
        [ "$www" = 1 ] && echo "  ServerAlias www.$host"
        echo "  DocumentRoot \"$ACME\""
        echo "  <Directory \"$ACME\">"
        echo "    Options None"
        echo "    AllowOverride None"
        echo "    Require all granted"
        echo "  </Directory>"
        echo "  RewriteEngine On"
        echo "  RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/"
        if [ "$secure" = 1 ]; then echo "  RewriteRule ^ https://$host%{REQUEST_URI} [R=301,L,NE]"; else echo "  RewriteRule ^ - [R=404,L]"; fi
        echo "</VirtualHost>"
        if [ "$secure" = 1 ]; then
            echo "<VirtualHost $LISTEN:443>"
            echo "  ServerName $host"
            [ "$www" = 1 ] && echo "  ServerAlias www.$host"
            echo "  DocumentRoot $SITE"
            echo "  UseCanonicalName Off"
            # Fasakhansta's own files do not open here (public/.htaccess).
            echo "  SetEnvIf Request_URI ^ GO_RESTAURANT_DOMAIN=1"
            echo "  RewriteEngine On"
            echo "  RewriteCond %{HTTP_HOST} ^www\. [NC]"
            echo "  RewriteRule ^ https://$host%{REQUEST_URI} [R=301,L,NE]"
            echo "  <FilesMatch \"\.(phtml|php[0-9]*)\$\">"
            echo "    SetHandler $handler"
            echo "  </FilesMatch>"
            echo "  SSLEngine on"
            echo "  SSLCertificateFile $CERTS/restaurant-$host/fullchain.pem"
            echo "  SSLCertificateKeyFile $CERTS/restaurant-$host/privkey.pem"
            echo "  SSLUseStapling off"
            echo "  RequestHeader set X-HTTPS 1"
            echo "</VirtualHost>"
        fi
    } > "$STATE/$host.new" && mv "$STATE/$host.new" "$file"
    apply && return 0
    if [ -e "$STATE/$host.before" ]; then mv "$STATE/$host.before" "$file"; else rm -f "$file"; fi
    return 1
}

tell() {
    local host=$1 state=$2
    [ "$(cat "$STATE/$host.told" 2>/dev/null)" = "$state" ] && return 0
    (cd "$SITE" && $REPORT "$host" "$state") </dev/null >/dev/null 2>&1 && echo "$state" > "$STATE/$host.told"
    echo "$(date '+%F %T') $host: $state"
}

connect() {
    local host=$1 found six www=0 names conf=$SITES/$1.conf
    if grep -q ':443>' "$conf" 2>/dev/null; then
        # Already works: looked at again every hour only.
        [ "$(cat "$STATE/$host.told" 2>/dev/null)" = ready ] && [ "$(age "$STATE/$host.seen")" -lt "$RECHECK" ] && return
    fi
    found=$(address A "$host" '^[0-9.]+$') || return
    six=$(address AAAA "$host" ':') || return
    if [ "$found" != "$IP" ]; then tell "$host" dns; return; fi
    if [ -n "$six" ]; then tell "$host" ipv6; return; fi
    [ "$(address A "www.$host" '^[0-9.]+$')" = "$IP" ] && [ -z "$(address AAAA "www.$host" ':')" ] && www=1
    if grep -q ':443>' "$conf" 2>/dev/null && { [ "$www" = 0 ] || grep -q 'ServerAlias' "$conf"; }; then
        touch "$STATE/$host.seen"; tell "$host" ready; return
    fi
    [ "$(age "$STATE/$host.failed")" -lt "$RETRY" ] && return
    if ! grep -q ':443>' "$conf" 2>/dev/null; then
        write_site "$host" "$www" 0 || { touch "$STATE/$host.failed"; tell "$host" server; return; }
        sleep "${SETTLE:-3}"
    elif [ "$www" = 1 ]; then
        # The working site also answers the certificate check for www from now on.
        write_site "$host" 1 1 || { touch "$STATE/$host.failed"; return; }
        sleep "${SETTLE:-3}"
    fi
    names=(-d "$host"); [ "$www" = 1 ] && names+=(-d "www.$host")
    if ! "$CERTBOT" certonly --webroot -w "$ACME" --cert-name "restaurant-$host" "${names[@]}" --expand --keep-until-expiring --non-interactive; then
        touch "$STATE/$host.failed"
        # One that already works keeps working without www.
        if grep -q ':443>' "$conf"; then write_site "$host" 0 1; tell "$host" ready; else tell "$host" certificate; fi
        return
    fi
    if write_site "$host" "$www" 1; then rm -f "$STATE/$host.failed"; touch "$STATE/$host.seen"; tell "$host" ready
    else touch "$STATE/$host.failed"; tell "$host" server; fi
}

shopt -s nullglob
for file in "$NAMES"/*; do
    host=${file##*/}
    valid "$host" && [ -f "$file" ] && [ ! -L "$file" ] || continue
    # Taken off and put back, or given to another restaurant: told again from the start.
    if ! cmp -s "$file" "$STATE/$host.kept"; then rm -f "$STATE/$host.told" "$STATE/$host.failed" "$STATE/$host.seen"; head -c 200 "$file" > "$STATE/$host.kept"; fi
    connect "$host"
done
for conf in "$SITES"/*.conf "$STATE"/*.kept; do
    host=${conf##*/}; host=${host%.conf}; host=${host%.kept}
    valid "$host" || continue
    [ -e "$NAMES/$host" ] && continue
    if [ -e "$SITES/$host.conf" ]; then
        mv "$SITES/$host.conf" "$STATE/$host.before"
        apply || { mv "$STATE/$host.before" "$SITES/$host.conf"; continue; }
        [ -d "$CERTS/restaurant-$host" ] && "$CERTBOT" delete --cert-name "restaurant-$host" --non-interactive
        echo "$(date '+%F %T') $host: removed"
    fi
    rm -f "$STATE/$host".{told,failed,seen,kept,before,new}
done
exit 0
