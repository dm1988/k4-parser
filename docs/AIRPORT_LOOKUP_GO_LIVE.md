# Airport lookup: go-live and undo

Moves `/api/v1/airports/lookup` from CrewCompass to k4, on both `k4.crewcompass.cc` and the old `crewcompass.cc` address. Afterwards only known clients can use it: the iOS app with a certificate, each Apple Shortcut with its own token.

All five server steps were completed on 31 December 2026. The steps are kept for undo, and for repeating the setup on another server.

**Before you start**

- The old address answers GET requests from anyone until step 5. After step 5, any client without a certificate or token gets 403. iOS versions before 1.0.1 can't look up airports either way: they use POST, which the old address blocked.
- Until step 5, the previous k4 release still works, because it reads airports from the old address. Keep this in mind for [undo](#undo).
- Run Artisan as `www-data`, as shown. The `deploy` user can't read CrewCompass's cached files. Replace anything in `<angle brackets>`.

## 1. Create the certificates and tokens

Do this on your Mac, in a folder outside any repository. `ca.key` can create new clients, so never copy it to the server.

```bash
mkdir -p ~/k4-airport-clients && cd ~/k4-airport-clients && umask 077

# Certificate authority, valid for 10 years
openssl ecparam -name prime256v1 -genkey -noout -out ca.key
openssl req -x509 -new -key ca.key -subj "/CN=K4 Airport Clients CA" -days 3650 \
  -addext "basicConstraints=critical,CA:TRUE,pathlen:0" \
  -addext "keyUsage=critical,keyCertSign,cRLSign" -out ca.crt

# iOS app certificate, valid for 5 years
printf '%s\n' 'basicConstraints=critical,CA:FALSE' 'keyUsage=critical,digitalSignature' 'extendedKeyUsage=clientAuth' > client.ext
openssl ecparam -name prime256v1 -genkey -noout -out ios-app.key
openssl req -new -key ios-app.key -subj "/CN=ios-app" -out ios-app.csr
openssl x509 -req -in ios-app.csr -CA ca.crt -CAkey ca.key -set_serial "0x$(openssl rand -hex 16)" \
  -days 1825 -extfile client.ext -out ios-app.crt

# The value for AIRPORT_LOOKUP_CERTIFICATE_SERIALS
echo "ios-app:$(openssl x509 -in ios-app.crt -noout -serial | cut -d= -f2)"
```

For each Shortcut, create a token. The server only stores its hash, so save the token in your password manager.

```bash
TOKEN=$(openssl rand -hex 32)
echo "Token for the Shortcut: $TOKEN"
# The value for AIRPORT_LOOKUP_TOKEN_HASHES
echo "my-shortcut:$(printf %s "$TOKEN" | openssl dgst -sha256 -r | cut -d' ' -f1)"
```

Copy only the public CA certificate to the server:

```bash
scp ca.crt <server>:/tmp/k4-airport-clients-ca.crt
ssh -t <server> 'sudo install -o root -g root -m 644 /tmp/k4-airport-clients-ca.crt /etc/nginx/k4-airport-clients-ca.crt'
```

## 2. Export the production airports

On the server:

```bash
cd /var/www/CrewCompass
sudo -u www-data env HOME=/tmp php artisan tinker --execute '$out = fopen("/tmp/airports.csv", "w"); $columns = ["id", "code_icao", "code_iata", "name", "type", "city", "state", "country", "latitude", "longitude", "elevation", "timezone"]; fputcsv($out, $columns, escape: ""); foreach (DB::table("airports")->select($columns)->orderBy("id")->cursor() as $row) { fputcsv($out, (array) $row, escape: ""); } fclose($out); echo DB::table("airports")->count()." rows";'
```

This only reads the database. Note the row count. Production had 5,639 rows.

## 3. Deploy k4 and import

1. Back up the database, the settings and the current version. The last line must say `-- Dump completed on …`.

   ```bash
   sudo mkdir -p /root/airport-lookup-backup
   sudo sh -c 'umask 077; mysqldump --single-transaction --routines k4_parser | gzip > /root/airport-lookup-backup/k4_parser.sql.gz'
   sudo cp -p /var/www/k4/.env /root/airport-lookup-backup/k4.env
   git -C /var/www/k4 rev-parse HEAD | sudo tee /root/airport-lookup-backup/k4-commit.txt
   sudo sh -c 'zcat /root/airport-lookup-backup/k4_parser.sql.gz | tail -1'
   ```

2. Add the values from step 1 to `/var/www/k4/.env`. Separate several clients with commas.

   ```dotenv
   AIRPORT_LOOKUP_CERTIFICATE_SERIALS=ios-app:<serial>
   AIRPORT_LOOKUP_TOKEN_HASHES=my-shortcut:<hash>,other-shortcut:<hash>
   ```

   Leave `AIRPORT_PROVIDER_URL` there for now. The new release ignores it, but undo needs it.
3. Deploy, then check and import the airports straight away. `deploy.sh` exists only on the server. It updates to the latest `main`, runs the migrations, rebuilds the caches and restarts the workers.

   ```bash
   cd /var/www/k4
   sudo ./deploy.sh \
     && sudo -u www-data php artisan airports:import /tmp/airports.csv --dry-run \
     && sudo -u www-data php artisan airports:import /tmp/airports.csv
   ```

Until the import finishes, k4 treats airport data as unavailable, and may keep doing so for 5 more minutes for airports looked up in that time.

The dry run must report the row count from step 2. Production gave 5,162 airports and 477 duplicates skipped. If the command lists duplicates that differ, check them before importing: the lowest ID is kept. The import can be repeated safely, and a file with errors changes nothing.

## 4. Turn on certificates for k4.crewcompass.cc

Back up both site files outside `sites-enabled`:

```bash
sudo cp -p /etc/nginx/sites-available/k4.crewcompass.cc /etc/nginx/sites-available/crewcompass-closed /root/airport-lookup-backup/
```

Edit the k4 site. Run this once, because a second run would add the lines again:

```bash
sudo sed -i \
  -e 's|^    ssl_protocols TLSv1.2 TLSv1.3;|&\n\n    # Airport lookup clients. Optional, so other visitors need no certificate.\n    ssl_client_certificate /etc/nginx/k4-airport-clients-ca.crt;\n    ssl_verify_client optional;|' \
  -e 's|^        fastcgi_param HTTPS on;|&\n        fastcgi_param SSL_CLIENT_VERIFY $ssl_client_verify;\n        fastcgi_param SSL_CLIENT_SERIAL $ssl_client_serial;|' \
  /etc/nginx/sites-available/k4.crewcompass.cc

sudo diff /root/airport-lookup-backup/k4.crewcompass.cc /etc/nginx/sites-available/k4.crewcompass.cc
```

The `diff` must show only these additions: the first group after `ssl_protocols`, the second after `fastcgi_param HTTPS on;`. If it shows nothing, the site file has changed since this was written, so add them by hand.

```nginx
# Airport lookup clients. Optional, so other visitors need no certificate.
ssl_client_certificate /etc/nginx/k4-airport-clients-ca.crt;
ssl_verify_client optional;

fastcgi_param SSL_CLIENT_VERIFY $ssl_client_verify;
fastcgi_param SSL_CLIENT_SERIAL $ssl_client_serial;
```

`optional` matters: with `on`, every k4 visitor would need a certificate.

Load it:

```bash
sudo nginx -t && sudo systemctl reload nginx
```

Then test from your Mac, in the folder from step 1:

```bash
check() {
  URL="https://$1/api/v1/airports/lookup"; CERT=(--cert ios-app.crt --key ios-app.key)
  echo "== $1"
  curl -s -w ' [%{http_code}, want 200]\n' "${CERT[@]}" "$URL?icao=KSDF"
  curl -s -w ' [%{http_code}, want 200]\n' "${CERT[@]}" -H 'Content-Type: application/json' -d '{"icao":"ksdf"}' "$URL"
  curl -s -w ' [%{http_code}, want 200]\n' -H "Authorization: Bearer $TOKEN" "$URL?iata=SDF"
  curl -s -w ' [%{http_code}, want 200]\n' -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d '{"icao":"ksdf"}' "$URL"
  curl -s -w ' [%{http_code}, want 404]\n' "${CERT[@]}" "$URL?icao=ZZZZ"
  curl -s -w ' [%{http_code}, want 403]\n' "$URL?icao=KSDF"
}
check k4.crewcompass.cc
```

`TOKEN` must still be set from step 1. Also open k4 in a browser and sign in. Don't continue until every line matches.

## 5. Move the old address to k4

The lookup block in `crewcompass-closed` already had its own list of settings, so only a few lines change. Run this once:

```bash
sudo sed -i \
  -e 's|^    ssl_protocols TLSv1.2 TLSv1.3;|&\n\n    # Airport lookup clients. Optional, so other visitors need no certificate.\n    ssl_client_certificate /etc/nginx/k4-airport-clients-ca.crt;\n    ssl_verify_client optional;|' \
  -e 's|^        fastcgi_param HTTPS on;|&\n        fastcgi_param SSL_CLIENT_VERIFY $ssl_client_verify;\n        fastcgi_param SSL_CLIENT_SERIAL $ssl_client_serial;|' \
  -e 's|^        limit_except GET {|        limit_except GET POST {|' \
  -e 's|SCRIPT_FILENAME /var/www/CrewCompass/public/index.php;|SCRIPT_FILENAME /var/www/k4/public/index.php;|' \
  -e 's|DOCUMENT_ROOT /var/www/CrewCompass/public;|DOCUMENT_ROOT /var/www/k4/public;|' \
  -e 's|SERVER_NAME crewcompass.cc;|SERVER_NAME k4.crewcompass.cc;|' \
  -e 's|HTTP_HOST crewcompass.cc;|HTTP_HOST k4.crewcompass.cc;|' \
  /etc/nginx/sites-available/crewcompass-closed

sudo diff /root/airport-lookup-backup/crewcompass-closed /etc/nginx/sites-available/crewcompass-closed
```

The `diff` must show the same additions as step 4, and these five changed lines:

```nginx
limit_except GET POST {
fastcgi_param SCRIPT_FILENAME /var/www/k4/public/index.php;
fastcgi_param DOCUMENT_ROOT /var/www/k4/public;
fastcgi_param SERVER_NAME k4.crewcompass.cc;
fastcgi_param HTTP_HOST k4.crewcompass.cc;
```

This line must stay exactly as it was:

```nginx
fastcgi_param REQUEST_URI /api/v1/airports/lookup$is_args$args;
```

**Never use `$request_uri` there.** It would let disguised addresses reach other k4 pages.

```bash
sudo nginx -t && sudo systemctl reload nginx
```

Test the old address, and confirm the rest of it is still closed:

```bash
check crewcompass.cc
curl -s -o /dev/null -w '[%{http_code}, want 410]\n' https://crewcompass.cc/login
curl -s -o /dev/null -w '[%{http_code}, want 410]\n' --path-as-is --cert ios-app.crt --key ios-app.key 'https://crewcompass.cc/api/v1/airports/lookup/../../../../login'
curl -s -o /dev/null -w '[%{http_code}, want 200]\n' https://crewcompass.cc/privacy
```

## 6. Finish

- In each Shortcut's "Get Contents of URL" action, add the header `Authorization` with the value `Bearer <token>`.
- Release iOS version 1.0.1 or later, which carries the certificate.
- Delete the export: `sudo rm /tmp/airports.csv`.
- Once you're sure you won't undo, and before shutting CrewCompass down for good, remove `AIRPORT_PROVIDER_URL` from k4's `.env` and run `sudo -u www-data php artisan config:cache` in `/var/www/k4`.
- **Before deleting `/var/www/CrewCompass`**, change where the `crewcompass.cc` HTTPS certificate renews. Its `/.well-known/acme-challenge/` block in `crewcompass-closed` still uses `/var/www/CrewCompass/public`. Update the certbot settings to match and test with `sudo certbot renew --dry-run`.

## Undo

Work in this order. The previous k4 release needs the old address to answer without a certificate.

1. Restore the old address:

   ```bash
   sudo cp -p /root/airport-lookup-backup/crewcompass-closed /etc/nginx/sites-available/crewcompass-closed
   sudo nginx -t && sudo systemctl reload nginx
   curl -s -w ' [%{http_code}, want 200]\n' 'https://crewcompass.cc/api/v1/airports/lookup?icao=KSDF'
   ```

   If only the old address is misbehaving, stop here. k4 keeps using its own airports.
2. Revert [pull request #31](https://github.com/dm1988/k4-parser/pull/31) on GitHub, check that `AIRPORT_PROVIDER_URL=https://crewcompass.cc/api/v1` is in k4's `.env`, then run `deploy.sh`. It always deploys the latest `main`, so going back to an older commit on the server doesn't last. Don't roll back the migration: the extra `airports` table does no harm.
3. Restore the k4 site:

   ```bash
   sudo cp -p /root/airport-lookup-backup/k4.crewcompass.cc /etc/nginx/sites-available/k4.crewcompass.cc
   sudo nginx -t && sudo systemctl reload nginx
   ```

Undo only works while CrewCompass and its database are still on the server.

## Managing clients later

| Task | What to do |
| --- | --- |
| Add a client | Create a certificate or token as in step 1 and add its entry to `.env` |
| Revoke a client | Remove its entry from `.env` |
| Update airports | Run `airports:import` with a new CSV. The API uses them at once, but k4's own pages can show earlier details for up to 30 days, or "not found" for up to 12 hours |

After any `.env` change, run `sudo -u www-data php artisan config:cache` in `/var/www/k4`.

- **A certificate inside an app can be extracted.** Anyone with the app file could copy it. It lets you identify the iOS app and cut it off, but it doesn't protect secrets. Revoking it stops every installed version that carries it.
- **Certificates expire.** nginx answers 400 to an expired one, so release an app version with a new certificate well before then. Both serials can be listed during the change.
