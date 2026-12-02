#!/usr/bin/env bash
set -euo pipefail

# Fail fast on slow or unreachable mirrors instead of hanging the build.
cat > /etc/apt/apt.conf.d/80-hbg-network <<'APT'
Acquire::Retries "5";
Acquire::http::Timeout "30";
Acquire::https::Timeout "30";
APT

# GitHub's hosted runners can time out connecting to the default Ubuntu
# archive. Prefer its Azure mirror and use HTTPS for the security archive.
ubuntu_sources=/etc/apt/sources.list.d/ubuntu.sources
grep -q '^URIs: http://archive.ubuntu.com/ubuntu/$' "$ubuntu_sources"
grep -q '^URIs: http://security.ubuntu.com/ubuntu/$' "$ubuntu_sources"
sed -i \
  -e 's|^URIs: http://archive.ubuntu.com/ubuntu/$|URIs: https://azure.archive.ubuntu.com/ubuntu/|' \
  -e 's|^URIs: http://security.ubuntu.com/ubuntu/$|URIs: https://security.ubuntu.com/ubuntu/|' \
  "$ubuntu_sources"

update_packages() {
  if apt-get -o APT::Update::Error-Mode=any update; then
    return
  fi

  if grep -q '^URIs: https://azure.archive.ubuntu.com/ubuntu/$' "$ubuntu_sources"; then
    echo "Package index update failed; retrying with the official Ubuntu archive." >&2
    sed -i 's|^URIs: https://azure.archive.ubuntu.com/ubuntu/$|URIs: https://archive.ubuntu.com/ubuntu/|' "$ubuntu_sources"
    apt-get -o APT::Update::Error-Mode=any update
  else
    echo "Package index update failed with the official Ubuntu archive." >&2
    return 1
  fi
}

# The vendor image already includes OLS, lsphp, curl, cron, tzdata, and the
# PHP extensions Municipio needs other than Tidy and Tideways.
update_packages
apt-get install -y --no-install-recommends python3 less zip "$PHP_VERSION-tidy"

# Pin the repository key and scope it to the Tideways repository.
readonly TIDEWAYS_KEY_SHA256=828bd5238e7fd404e28c392ad362fc85f80958f86267903bdad925009bcc7b7d
curl -fsSL --retry 3 --connect-timeout 30 \
  -o /usr/share/keyrings/tideways.asc https://packages.tideways.com/key.gpg
echo "$TIDEWAYS_KEY_SHA256  /usr/share/keyrings/tideways.asc" | sha256sum -c -
echo 'deb [signed-by=/usr/share/keyrings/tideways.asc] https://packages.tideways.com/apt-packages-main any-version main' \
  > /etc/apt/sources.list.d/tideways.list
update_packages
apt-get install -y --no-install-recommends tideways-php

# Resolve the lsphp ini path (the PHP minor-version subdir is glob-expanded).
php_ini_candidates=("$LS_FD/$PHP_VERSION"/etc/php/*/litespeed/php.ini)
[ "${#php_ini_candidates[@]}" -eq 1 ] ||
  { echo "Expected one lsphp php.ini under $LS_FD/$PHP_VERSION/etc/php/" >&2; exit 1; }
php_ini=${php_ini_candidates[0]}
if [ ! -f "$php_ini" ]; then
  echo "Could not locate lsphp php.ini under $LS_FD/$PHP_VERSION/etc/php/" >&2
  exit 1
fi

# Append Municipio overrides. PHP honours last-definition-wins, so this
# overrides the shipped defaults without mutating them in place.
cat >> "$php_ini" <<'INI'

; --- Municipio overrides ---
; memory_limit is set at runtime from PHP_MEMORY_LIMIT (see configure-runtime.sh).
upload_max_filesize = 1024M
post_max_size = 1024M
max_execution_time = 300

opcache.validate_timestamps = 0
opcache.memory_consumption = 256
opcache.max_accelerated_files = 20000
opcache.interned_strings_buffer = 16
INI

# Build-time default for PHP_MEMORY_LIMIT, so `RUN php ...` in the Municipio
# build sees the same limit. configure-runtime.sh rewrites this file on every start;
# keep the file name and default in sync with configure-runtime.sh.
php_etc=${php_ini%/litespeed/php.ini}
printf 'memory_limit = 512M\n' > "$php_etc/mods-available/50-hbg-runtime.ini"

# Tideways ships one .so per PHP version; link the one for this lsphp into
# its extension dir. Its ini (from tideways-php) stays in mods-available, so
# the extension is always loaded.
php_version=$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION, PHP_ZTS ? "-zts" : "";')
extension_dir=$(php -r 'echo ini_get("extension_dir");')
tideways_extension="/usr/lib/tideways/tideways-php-$php_version.so"
[ -f "$tideways_extension" ] || { echo "Missing $tideways_extension" >&2; exit 1; }
ln -sf "$tideways_extension" "$extension_dir/tideways.so"
for ext in tidy tideways; do
  [ -f "$php_etc/mods-available/$ext.ini" ] || { echo "Missing $ext.ini in $php_etc/mods-available" >&2; exit 1; }
done

# Relay's packaged build bundles hiredis and Concurrency Kit. Pin both the
# PHP 8.3 ABI and the archive checksum; fail rather than guess on a new base.
readonly RELAY_VERSION=v0.62.0
lsphp="$LS_FD/$PHP_VERSION/bin/lsphp"
relay_tmp=$(mktemp -d)
printf '%s\n' '<?php echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION, ":", PHP_ZTS;' > "$relay_tmp/version.php"
[ "$("$lsphp" -q "$relay_tmp/version.php")" = '8.3:0' ] ||
  { echo "Relay requires non-ZTS lsphp 8.3" >&2; exit 1; }
case "$(dpkg --print-architecture)" in
  amd64) relay_arch=x86-64; relay_sha256=70f7a3ccdf34227e995cc2a3c74f7f31dcf9311b8bed6dad5f3ca1c48c4f98d8 ;;
  arm64) relay_arch=aarch64; relay_sha256=01a84e77608cd8828bc0a8703d1704026b347e2108049fb4688cf78899fbb87e ;;
  *) echo "Unsupported Relay architecture" >&2; exit 1 ;;
esac
curl -fsSL --retry 3 --connect-timeout 30 \
  "https://builds.r2.relay.so/$RELAY_VERSION/relay-$RELAY_VERSION-php8.3-debian-$relay_arch+libssl3.tar.gz" \
  -o "$relay_tmp/relay.tar.gz"
echo "$relay_sha256  $relay_tmp/relay.tar.gz" | sha256sum -c -
tar -xzf "$relay_tmp/relay.tar.gz" --strip-components=1 -C "$relay_tmp"
printf '%s\n' '<?php echo ini_get("extension_dir");' > "$relay_tmp/extension-dir.php"
relay_extension_dir=$("$lsphp" -q "$relay_tmp/extension-dir.php")
install -m 755 "$relay_tmp/relay-pkg.so" "$relay_extension_dir/relay.so"
sed -i "s/00000000-0000-0000-0000-000000000000/$(cat /proc/sys/kernel/random/uuid)/g" "$relay_extension_dir/relay.so"
ldd "$relay_extension_dir/relay.so" > "$relay_tmp/dependencies"
if grep -q 'not found' "$relay_tmp/dependencies"; then
  cat "$relay_tmp/dependencies" >&2
  exit 1
fi
# The vendor image scans mods-available for lsphp. Load after serializers and
# before 60-hbg-ini-settings.ini, so runtime overrides take precedence.
printf 'extension = relay.so\nrelay.maxmemory = 0\n' > "$php_etc/mods-available/50-hbg-relay.ini"
printf '%s\n' '<?php if (!extension_loaded("relay") || phpversion("relay") !== "0.62.0" || ini_get("relay.maxmemory") !== "0") exit(1);' > "$relay_tmp/check.php"
"$lsphp" -q "$relay_tmp/check.php"
rm -rf "$relay_tmp"

# Cleanup
apt-get clean
rm -rf /var/lib/apt/lists/*
