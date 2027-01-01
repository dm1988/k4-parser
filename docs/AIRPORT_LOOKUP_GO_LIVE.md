# Airport lookup: go-live and undo

Moves `/api/v1/airports/lookup` from CrewCompass to k4, on both `k4.crewcompass.cc` and the old `crewcompass.cc` address. Afterwards only known clients can use it: the iOS app with a certificate, each Apple Shortcut with its own token.

**Before you start**

- The old address answers anyone until step 5. After step 5, any client without a certificate or token gets 403, including iOS app versions already installed.
- Until step 5, the previous k4 release still works, because it reads airports from the old address. Keep this in mind for [undo](#undo).
- Run server commands as the user that normally runs Artisan for that app. Replace anything in `<angle brackets>`.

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

On the server, in the CrewCompass application folder:

```bash
php artisan tinker --execute '$out = fopen("/tmp/airports.csv", "w"); $columns = ["id", "code_icao", "code_iata", "name", "type", "city", "state", "country", "latitude", "longitude", "elevation", "timezone"]; fputcsv($out, $columns, escape: ""); foreach (DB::table("airports")->select($columns)->orderBy("id")->cursor() as $row) { fputcsv($out, (array) $row, escape: ""); } fclose($out); echo DB::table("airports")->count()." rows";'
```

This only reads the database. Note the row count. The local copy had 47,555 rows.

## 3. Deploy k4 and import

1. Back up the k4 database.
2. Add the values from step 1 to k4's production `.env`. Separate several clients with commas.

   ```dotenv
   AIRPORT_LOOKUP_CERTIFICATE_SERIALS=ios-app:<serial>
   AIRPORT_LOOKUP_TOKEN_HASHES=my-shortcut:<hash>,other-shortcut:<hash>
   ```

   Leave `AIRPORT_PROVIDER_URL` there for now. The new release ignores it, but undo needs it.
3. Deploy the release as usual, including `php artisan migrate --force`, `php artisan optimize` and `php artisan queue:restart`.
4. Straight away, in `/var/www/k4`, check the file and then import it:

   ```bash
   php artisan airports:import /tmp/airports.csv --dry-run
   php artisan airports:import /tmp/airports.csv
   ```

Until the import finishes, k4 treats airport data as unavailable, and may keep doing so for 5 more minutes for airports looked up in that time.

The dry run must report the row count from step 2. The local copy gave 47,079 airports and 476 duplicates skipped, with no differences between duplicates. If the command lists duplicates that differ, check them before importing: the lowest ID is kept. The import can be repeated safely, and a file with errors changes nothing.

## 4. Turn on certificates for k4.crewcompass.cc

Back up both site files outside `sites-enabled`, and find k4's PHP socket:

```bash
sudo mkdir -p /root/airport-lookup-backup
sudo cp -p /etc/nginx/sites-available/<k4-site> /etc/nginx/sites-available/crewcompass-closed /root/airport-lookup-backup/
grep -n fastcgi_pass /etc/nginx/sites-available/<k4-site>
```

In the k4 site's HTTPS `server` block, add:

```nginx
ssl_client_certificate /etc/nginx/k4-airport-clients-ca.crt;
ssl_verify_client optional;
```

`optional` matters: with `on`, every k4 visitor would need a certificate.

In the same site's PHP `location` block, add these beside the existing `fastcgi_param` lines, after any `include`:

```nginx
fastcgi_param SSL_CLIENT_VERIFY $ssl_client_verify;
fastcgi_param SSL_CLIENT_SERIAL $ssl_client_serial;
```

Then run `sudo nginx -t && sudo systemctl reload nginx`, and test from the folder in step 1:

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

Edit `/etc/nginx/sites-available/crewcompass-closed`. Add the same two `ssl_` lines from step 4 to its HTTPS `server` block for `crewcompass.cc`, then replace the lookup block with:

```nginx
location = /api/v1/airports/lookup {
    limit_except GET POST { deny all; }

    include fastcgi_params;
    fastcgi_pass <the socket from the k4 site>;
    fastcgi_param SCRIPT_FILENAME /var/www/k4/public/index.php;
    fastcgi_param SCRIPT_NAME /index.php;
    fastcgi_param DOCUMENT_ROOT /var/www/k4/public;
    fastcgi_param HTTP_HOST k4.crewcompass.cc;
    fastcgi_param SERVER_NAME k4.crewcompass.cc;
    fastcgi_param REQUEST_URI /api/v1/airports/lookup$is_args$args;
    fastcgi_param SSL_CLIENT_VERIFY $ssl_client_verify;
    fastcgi_param SSL_CLIENT_SERIAL $ssl_client_serial;
}
```

- **Never use `$request_uri` here.** It would let disguised addresses reach other k4 pages.
- Keep `include fastcgi_params` first, so the fixed values below it win.

```bash
sudo nginx -t && sudo systemctl reload nginx
```

Test the old address, and confirm the rest of it is still closed:

```bash
check crewcompass.cc
curl -s -o /dev/null -w '%{http_code}\n' https://crewcompass.cc/login
curl -s -o /dev/null -w '%{http_code}\n' --path-as-is --cert ios-app.crt --key ios-app.key 'https://crewcompass.cc/api/v1/airports/lookup/../../../../login'
```

The last two must give the normal "closed" response, not a k4 page.

## 6. Finish

- In each Shortcut's "Get Contents of URL" action, add the header `Authorization` with the value `Bearer <token>`.
- Release the iOS app version that carries the certificate.
- Delete the export: `rm /tmp/airports.csv`.
- Once you're sure you won't undo, and before shutting CrewCompass down for good, remove `AIRPORT_PROVIDER_URL` from k4's `.env` and run `php artisan config:cache`.

## Undo

Work in this order. The previous k4 release needs the old address to answer without a certificate.

1. Restore the old address:

   ```bash
   sudo cp -p /root/airport-lookup-backup/crewcompass-closed /etc/nginx/sites-available/crewcompass-closed
   sudo nginx -t && sudo systemctl reload nginx
   curl -s -w ' [%{http_code}, want 200]\n' 'https://crewcompass.cc/api/v1/airports/lookup?icao=KSDF'
   ```

   If only the old address is misbehaving, stop here. k4 keeps using its own airports.
2. Redeploy the previous k4 release, check that `AIRPORT_PROVIDER_URL=https://crewcompass.cc/api/v1` is in its `.env`, then run `php artisan optimize` and `php artisan queue:restart`. Don't roll back the migration: the extra `airports` table does no harm.
3. Restore the k4 site file the same way as in step 1, then test and reload nginx.

Undo only works while CrewCompass and its database are still on the server.

## Managing clients later

| Task | What to do |
| --- | --- |
| Add a client | Create a certificate or token as in step 1 and add its entry to `.env` |
| Revoke a client | Remove its entry from `.env` |
| Update airports | Run `airports:import` with a new CSV. The API uses them at once, but k4's own pages can show earlier details for up to 30 days, or "not found" for up to 12 hours |

After any `.env` change, run `php artisan config:cache`.

- **A certificate inside an app can be extracted.** Anyone with the app file could copy it. It lets you identify the iOS app and cut it off, but it doesn't protect secrets. Revoking it stops every installed version that carries it.
- **Certificates expire.** nginx answers 400 to an expired one, so release an app version with a new certificate well before then. Both serials can be listed during the change.
