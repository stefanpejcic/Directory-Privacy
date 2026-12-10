# Directory Privacy

OpenPanel plugin that password protects folders of a website, or the whole website, with HTTP basic authentication.

![Directory Privacy in OpenPanel](screenshot.png)

- **Apache / LiteSpeed:** adds a marked block at the top of the folder's `.htaccess`.
- **Nginx / OpenResty:** adds tagged lines after each `server_name` of the domain's virtual host file, runs `nginx -t` and reloads. If the test fails the lines are taken out again.
- **OpenLiteSpeed:** not supported, it doesn't read auth rules from `.htaccess`.

Users and bcrypt hashes are kept in `/var/www/html/.htpasswds/<domain>/`, outside every document root. Everything runs with the plugin's actions in the user's own PHP and web server containers.

## Install

```bash
git clone https://github.com/stefanpejcic/Directory-Privacy /etc/openpanel/openpanel/plugins/directory-privacy
```

Turn it on in **OpenAdmin > Settings > Modules** and add `directory-privacy` to the feature sets of the plans that should get it.

## Develop

The PHP code of the actions lives in `src/`. After changing it, rebuild `actions.json`:

```bash
python3 tools/build.py
```
