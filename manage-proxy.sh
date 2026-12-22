#!/usr/bin/env bash

set -euo pipefail

APACHE_PATH="/etc/apache2"
ENVIRONMENT=""
INSTALL=0
UNINSTALL=0
CONF_NAME="vufind-banner-proxy"

usage() {
  cat <<'EOF'
Usage:
  manage-proxy.sh --install [--environment live|dev|test] [--apache-path /etc/apache2]
  manage-proxy.sh --uninstall [--apache-path /etc/apache2]
EOF
}

require_root() {
  if [[ "${EUID}" -ne 0 ]]; then
    printf '%s\n' 'The banner proxy installer must be run as root (use sudo).' >&2
    exit 1
  fi
}

api_base() {
  case "$1" in
    live) printf '%s\n' 'http://api-1.freelibrary.org/api/v1' ;;
    dev) printf '%s\n' 'http://dev-api.freelibrary.org/api/v1' ;;
    test) printf '%s\n' 'http://test-api.freelibrary.org/api/v1' ;;
    *) printf 'Unknown API environment: %s\n' "$1" >&2; exit 1 ;;
  esac
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --install) INSTALL=1; shift ;;
    --uninstall) UNINSTALL=1; shift ;;
    --environment) ENVIRONMENT="$2"; shift 2 ;;
    --environment=*) ENVIRONMENT="${1#*=}"; shift ;;
    --apache-path) APACHE_PATH="$2"; shift 2 ;;
    --apache-path=*) APACHE_PATH="${1#*=}"; shift ;;
    --help) usage; exit 0 ;;
    *) printf 'Unknown option: %s\n' "$1" >&2; usage >&2; exit 1 ;;
  esac
done

if [[ "$INSTALL" -eq 1 && "$UNINSTALL" -eq 1 ]]; then
  printf '%s\n' 'Choose either --install or --uninstall, not both.' >&2
  exit 1
fi

conf_available="$APACHE_PATH/conf-available"
generated_config="$conf_available/$CONF_NAME.conf"
ssl_vhost_config="$APACHE_PATH/sites-available/default-ssl.conf"
ssl_vhost_enabled="$APACHE_PATH/sites-enabled/default-ssl.conf"
vufind_vhost_config="$APACHE_PATH/conf-available/vufind.conf"
[[ -f "$vufind_vhost_config" ]] || vufind_vhost_config="$APACHE_PATH/conf-enabled/vufind.conf"

strip_vhost_rewrite_inherit() {
  local config="$1"
  local temp

  temp="$(mktemp)"
  if ! awk '
    function is_engine_on(line) {
      return line ~ /^[ \t]*RewriteEngine[ \t]+On[ \t]*$/
    }
    function is_inherit(line) {
      return line ~ /^[ \t]*RewriteOptions[ \t]+Inherit[ \t]*$/
    }
    in_block {
      block = block $0 "\n"
      if (is_engine_on($0)) {
        block_has_engine = 1
      }
      if (is_inherit($0)) {
        block_has_inherit = 1
      }
      if ($0 ~ /^[ \t]*<\/IfModule>[ \t]*$/) {
        in_block = 0
        if (!(block_has_engine && block_has_inherit)) {
          printf "%s", block
        }
        block = ""
        block_has_engine = 0
        block_has_inherit = 0
      }
      next
    }
    pending != "" {
      if (is_inherit($0)) {
        pending = ""
        next
      }
      print pending
      pending = ""
    }
    $0 ~ /^[ \t]*<IfModule[ \t]+mod_rewrite\.c>[ \t]*$/ {
      in_block = 1
      block = $0 "\n"
      block_has_engine = 0
      block_has_inherit = 0
      next
    }
    is_engine_on($0) {
      pending = $0
      next
    }
    { print }
    END {
      if (pending != "") {
        print pending
      }
      if (in_block && block != "") {
        printf "%s", block
      }
    }
  ' "$config" > "$temp"; then
    rm -f "$temp"
    printf 'Failed to remove rewrite-inherit settings from %s\n' "$config" >&2
    exit 1
  fi

  cat "$temp" > "$config"
  rm -f "$temp"
}

insert_vhost_rewrite_inherit() {
  local config="$1"
  local mode="$2"
  local stripped
  local temp

  stripped="$(mktemp)"
  temp="$(mktemp)"
  if ! awk '
    function is_engine_on(line) {
      return line ~ /^[ \t]*RewriteEngine[ \t]+On[ \t]*$/
    }
    function is_inherit(line) {
      return line ~ /^[ \t]*RewriteOptions[ \t]+Inherit[ \t]*$/
    }
    in_block {
      block = block $0 "\n"
      if (is_engine_on($0)) {
        block_has_engine = 1
      }
      if (is_inherit($0)) {
        block_has_inherit = 1
      }
      if ($0 ~ /^[ \t]*<\/IfModule>[ \t]*$/) {
        in_block = 0
        if (!(block_has_engine && block_has_inherit)) {
          printf "%s", block
        }
        block = ""
        block_has_engine = 0
        block_has_inherit = 0
      }
      next
    }
    pending != "" {
      if (is_inherit($0)) {
        pending = ""
        next
      }
      print pending
      pending = ""
    }
    $0 ~ /^[ \t]*<IfModule[ \t]+mod_rewrite\.c>[ \t]*$/ {
      in_block = 1
      block = $0 "\n"
      block_has_engine = 0
      block_has_inherit = 0
      next
    }
    is_engine_on($0) {
      pending = $0
      next
    }
    { print }
    END {
      if (pending != "") {
        print pending
      }
      if (in_block && block != "") {
        printf "%s", block
      }
    }
  ' "$config" > "$stripped"; then
    rm -f "$stripped" "$temp"
    printf 'Failed to update rewrite-inherit settings in %s\n' "$config" >&2
    exit 1
  fi

  if ! awk -v mode="$mode" '
    {
      if (!in_vh && $0 ~ /^[ \t]*<VirtualHost([ \t]|>)/) {
        in_vh = 1
        vh_count = 1
        vh[1] = $0
        has_serving = 0
        next
      }
      if (in_vh) {
        vh_count++
        vh[vh_count] = $0
        if ($0 ~ /^[ \t]*DocumentRoot[ \t]/ || $0 ~ /^[ \t]*SetEnv[ \t]+VUFIND_(HOME|LOCAL_DIR|LOCAL_MODULES)([ \t]|$)/) {
          has_serving = 1
        }
        if ($0 ~ /^[ \t]*<\/VirtualHost>[ \t]*$/) {
          qualifies = (mode == "ssl443") ? (vh[1] ~ /:443([ \t]|>)/) : has_serving
          print vh[1]
          if (qualifies) {
            print "    <IfModule mod_rewrite.c>"
            print "        RewriteEngine On"
            print "        RewriteOptions Inherit"
            print "    </IfModule>"
            inserted = 1
          }
          for (i = 2; i <= vh_count; i++) {
            print vh[i]
          }
          in_vh = 0
          vh_count = 0
          next
        }
        next
      }
      print
    }
    END {
      if (in_vh) {
        for (i = 1; i <= vh_count; i++) {
          print vh[i]
        }
      }
      if (!inserted) {
        exit 1
      }
    }
  ' "$stripped" > "$temp"; then
    rm -f "$stripped" "$temp"
    printf 'Warning: No matching <VirtualHost> block found in %s; skipping rewrite-inherit update.\n' "$config" >&2
    return 0
  fi

  cat "$temp" > "$config"
  rm -f "$stripped" "$temp"
}

install_vhost_rewrite_inherit() {
  local config=""
  local mode=""

  if [[ -e "$ssl_vhost_enabled" && -f "$ssl_vhost_config" ]] \
      && grep -Eq '^[ \t]*<VirtualHost[^>]*:443([ \t]|>)' "$ssl_vhost_config"; then
    config="$ssl_vhost_config"
    mode="ssl443"
  elif [[ -f "$vufind_vhost_config" ]] \
      && grep -Eq '^[ \t]*<VirtualHost([ \t]|>)' "$vufind_vhost_config"; then
    config="$vufind_vhost_config"
    mode="serving"
  else
    printf 'Warning: No Apache vhost config with a <VirtualHost *:443> block (%s) or VuFind vhost (%s) found; skipping rewrite-inherit update.\n' "$ssl_vhost_config" "$vufind_vhost_config" >&2
    return 0
  fi

  insert_vhost_rewrite_inherit "$config" "$mode"
}

uninstall_vhost_rewrite_inherit() {
  local config
  local found=0

  for config in "$ssl_vhost_config" "$vufind_vhost_config"; do
    [[ -f "$config" ]] || continue
    found=1
    if grep -Eq '^[ \t]*RewriteOptions[ \t]+Inherit[ \t]*$' "$config"; then
      strip_vhost_rewrite_inherit "$config"
    fi
  done

  if [[ "$found" -eq 0 ]]; then
    printf 'Warning: Apache vhost configs not found (%s, %s); skipping rewrite-inherit cleanup.\n' "$ssl_vhost_config" "$vufind_vhost_config" >&2
  fi
}

write_config() {
  local api="$1"
  cat > "$generated_config" <<EOF
<IfModule mod_ssl.c>
    SSLProxyEngine On
</IfModule>

<IfModule mod_headers.c>
    <Location "/assets/json/banner.json">
        Header always set Cache-Control "no-store, no-cache, must-revalidate, max-age=0"
        Header always set Pragma "no-cache"
        Header always set Expires "0"
    </Location>
</IfModule>

<IfModule mod_rewrite.c>
    RewriteEngine On

    RewriteCond %{QUERY_STRING} ^expired_after=([^&]+)&published_before=([^&]+)
    RewriteRule ^/?assets/json/banner\.json$ ${api}/announcements?types=2,3&sort=publish_at&direction=asc&expired_after=%1&published_before=%2 [P,END,NE]

    RewriteRule ^/?assets/json/banner\.json$ ${api}/announcements?types=2,3&sort=publish_at&direction=asc [P,END,NE,QSD]
</IfModule>
EOF
}

if [[ "$INSTALL" -eq 1 ]]; then
  require_root
  [[ -d "$conf_available" ]] || {
    printf 'Apache conf-available directory not found: %s\n' "$conf_available" >&2
    exit 1
  }
  if [[ -z "$ENVIRONMENT" ]]; then
    read -r -p 'Banner API environment (live/dev/test): ' ENVIRONMENT
  fi
  export APACHE_CONFDIR="$APACHE_PATH"
  write_config "$(api_base "$ENVIRONMENT")"
  install_vhost_rewrite_inherit
  a2enmod proxy proxy_http ssl headers rewrite
  a2enconf "$CONF_NAME"
  printf 'Banner proxy installed using %s. Restart Apache before testing.\n' "$ENVIRONMENT"
elif [[ "$UNINSTALL" -eq 1 ]]; then
  require_root
  export APACHE_CONFDIR="$APACHE_PATH"
  uninstall_vhost_rewrite_inherit
  a2disconf "$CONF_NAME" >/dev/null 2>&1 || true
  rm -f "$generated_config"
  printf '%s\n' 'Banner proxy removed. Restart Apache before testing.'
else
  usage
fi
