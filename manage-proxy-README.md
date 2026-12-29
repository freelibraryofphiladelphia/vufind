# Banner Proxy Management

This script installs the same-origin banner endpoint used by the catalog:

```text
/assets/json/banner.json
```

Apache proxies that virtual route to the selected announcements API. No physical JSON asset is created.

## Install

Run from the repository root on Debian/Ubuntu:

```bash
sudo bash manage-proxy.sh --install --environment live
sudo systemctl restart apache2
```

Available environments are `live`, `dev`, and `test`.

The script writes `/etc/apache2/conf-available/vufind-banner-proxy.conf`, enables it with `a2enconf`, and uses `a2enmod` for the required proxy, remote IP, SSL, headers, and rewrite modules. The generated config trusts `CF-Connecting-IP` for real client-IP logging, updates the `combined` log format to use `%a`, and suppresses `X-Forwarded-For` on proxy requests so the API continues to see the local Apache peer. It also adds a marked `mod_rewrite` block (`# BEGIN VUFIND BANNER PROXY` / `# END VUFIND BANNER PROXY`, containing `RewriteEngine On` and `RewriteOptions Inherit`) inside the serving `<VirtualHost>` because Apache does not inherit main-server rewrite rules into virtual hosts: first the enabled `/etc/apache2/sites-available/default-ssl.conf` `<VirtualHost *:443>` block, or otherwise the VuFind virtual host in `vufind.conf` (the block containing `DocumentRoot`/`VUFIND_*`, so an HTTP redirect vhost is left untouched). If neither config or a matching vhost block is present, the script prints a warning and continues without that update.

Use `--apache-path` for a non-default Apache configuration directory.

## Uninstall

```bash
sudo bash manage-proxy.sh --uninstall
sudo systemctl restart apache2
```

Uninstall disables the `vufind-banner-proxy` Apache configuration, removes its generated file, and removes only the marked rewrite-inherit block from `default-ssl.conf`/`vufind.conf`. It does not modify VuFind’s install, override, or application directories, and it leaves any other rewrite blocks untouched.

The proxy fixes `types=2,3`, `sort=publish_at`, and `direction=asc`. It forwards only the `expired_after` and `published_before` date filters and marks responses non-cacheable.
