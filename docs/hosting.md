# Hosting

The live system of Miaumiau will run on [Uberspace](https://uberspace.de). This
document lists what the live system needs, how to set it up on Uberspace, and
how to change the app if it ever has to run on a classic webspace without
long-running processes (for example All-Inkl).

Items marked **Check** were not confirmed for the current Uberspace version
when this document was written. Check them before the first deployment and
update this document.

## Requirements of the live system

| Requirement | Why | Uberspace |
|---|---|---|
| PHP 8.4 or later, extensions `gd`, `intl`, `pdo_mysql` | Symfony 8.2, avatar images, translations, database | 8.3, 8.4 (default) and 8.5 |
| MariaDB or MySQL | Games, accounts, login log | MariaDB. **Check** the version with `mariadb --version` |
| A long-running process | The Mercure hub keeps the connections of the browsers open | Uberspace 8: systemd user services. Uberspace 7: supervisord |
| The subscription API of the hub (directive `subscriptions`) | The app asks the hub which players are connected (`ONLINE-03`) | Part of the hub, see below |
| A path of the app forwarded to the hub | The browser reaches the hub at `/.well-known/mercure` on the address of the app | Web backends (`uberspace web backend set`). **Check** the command on Uberspace 8 |
| SSH | Composer, migrations, `app:user:role` | Yes |
| Cron | `app:login-log:prune` once a day | Yes |
| HTTPS | Secure cookies, `__Secure-` prefix of the Mercure cookie | Let's Encrypt, automatic |
| SMTP | Account mails | Uberspace mail, or an existing mailbox (for example at All-Inkl) |

The local environment must use a PHP version that the live system offers.
Uberspace offers PHP 8.5 at most, so DDEV must not run a later version.

## Domain

The domain can stay at its current registrar. A subdomain points to
Uberspace:

1. On Uberspace: `uberspace web domain add miaumiau.example.org`. The command
   prints the IPv4 and IPv6 addresses of the host.
2. At the registrar: add an `A` record (IPv4) and an `AAAA` record (IPv6) for
   the subdomain.
3. Uberspace gets the certificate when the records are active.

Every Uberspace account also has the address `<account>.uber.space`, which can
be used for a test before the DNS records change.

## Setup on Uberspace

1. Choose the PHP version, the same as in `.ddev/config.yaml`:

   ```bash
   uberspace tool php version set 8.5
   ```

   (Uberspace 7: `uberspace tools version use php 8.5`.)
2. Deploy the code to a directory outside the document root, for example
   `~/miaumiau`, and point the document root of the domain to
   `~/miaumiau/public`. **Check** how Uberspace 8 maps a domain to a directory.
3. Write `.env.local` on the server with `APP_ENV=prod`, a new `APP_SECRET`,
   `DATABASE_URL`, `MAILER_DSN`, `MAILER_SENDER`, `DEFAULT_URI` and the
   Mercure variables below. Never commit this file.
4. Install and build:

   ```bash
   composer install --no-dev --optimize-autoloader
   php bin/console doctrine:migrations:migrate --no-interaction
   php bin/console importmap:install
   php bin/console asset-map:compile
   php bin/console cache:clear
   ```

5. Web server rewrites: requests for paths that are not files must go to
   `public/index.php`. On Apache this needs a `.htaccess` file
   (`composer require symfony/apache-pack`). **Check** which web server
   Uberspace 8 uses for PHP.
6. Make `public/uploads/avatars/` writable. It must survive a deployment.
7. Cron for the login log:

   ```bash
   0 4 * * * cd ~/miaumiau && php bin/console app:login-log:prune
   ```

8. Make the first admin: `php bin/console app:user:role <email> admin`.
9. Trust the proxy of Uberspace, so that the login log gets the real IP
   address of a player and the login throttling counts per player, not for
   everybody at once. Symfony reads the setting from `.env.local`:

   ```dotenv
   SYMFONY_TRUSTED_PROXIES=127.0.0.1,::1
   ```

   **Check** the address of the proxy: log in, then open your entry in the
   admin area. The login log must show your own address with the last block
   as 0 (compare with a "what is my IP" page), not `127.0.0.0`. If it shows a
   private address such as `10.x.x.0`, use `private_ranges` instead of
   `127.0.0.1,::1`.
10. Operator details for the Impressum and the Datenschutzerklärung, in
    `.env.local`:

    ```dotenv
    LEGAL_NAME="<first name and surname>"
    LEGAL_ADDRESS="<street and number>, <postcode and town>"
    LEGAL_EMAIL=<address that answers>
    ```

## Before the launch

- [ ] Every **Check** in this document is answered.
- [ ] `.env.local` has `APP_ENV=prod`, a new `APP_SECRET`, the Mercure
      variables, `SYMFONY_TRUSTED_PROXIES` and the three `LEGAL_` variables.
- [ ] `/impressum` and `/datenschutz` show the operator, without a red notice.
- [ ] The Datenschutzerklärung is read and checked by the operator: the
      hosting section (Uberspace, server logs) and the mail section (which
      mail server sends the account mails) depend on the live setup. The text
      is a draft, not legal advice.
- [ ] A contract for data processing (Auftragsverarbeitungsvertrag) with
      Uberspace, and with the mail provider if it is not Uberspace.
- [ ] An unknown address such as `/gibt-es-nicht` shows the German error page
      "Seite nicht gefunden", not the Symfony debug page.
- [ ] The login log in the admin area shows real, shortened IP addresses.
- [ ] The cron job for `app:login-log:prune` runs: the Datenschutzerklärung
      promises deletion after 90 days.
- [ ] A game with two humans in two browsers: moves arrive live, and a closed
      tab shows "Verbindung weg".
- [ ] Registration with a real mailbox: the confirmation mail arrives and is
      not marked as spam.

## Mercure hub on Uberspace

The hub is the binary of the [Mercure releases](https://github.com/dunglas/mercure/releases)
(Linux x86_64, legacy build or Caddy build), version 1.x as in DDEV.

1. Download the binary to `~/mercure/` and run it on a local port, for example
   3000, with the same settings as `.ddev/docker-compose.mercure.yaml`:
   - `SERVER_NAME=:3000`
   - `MERCURE_PUBLISHER_JWT_KEY` and `MERCURE_SUBSCRIBER_JWT_KEY`: a new long
     random secret, the same as `MERCURE_JWT_SECRET` of the app
   - `MERCURE_TRUSTED_ISSUERS`: the address of the app, the same as
     `MERCURE_JWT_ISSUER`
   - `MERCURE_EXTRA_DIRECTIVES`: `resource_identifier
     https://<domain>/.well-known/mercure`, the same as `MERCURE_JWT_AUDIENCE`.
     No `cookie_name`: in production both sides use
     `__Secure-mercure_access_token`. On a second line `subscriptions`: the
     app asks the hub which players are connected (`ONLINE-03`).
2. Run the hub as a service that restarts by itself: a systemd user service on
   Uberspace 8, a file in `~/etc/services.d/` on Uberspace 7.
3. Forward the path to the hub:

   ```bash
   uberspace web backend set /.well-known/mercure --http --port 3000
   ```

4. Variables of the app in `.env.local`:

   ```dotenv
   MERCURE_URL=http://localhost:3000/.well-known/mercure
   MERCURE_PUBLIC_URL=https://<domain>/.well-known/mercure
   MERCURE_JWT_SECRET=<the secret of step 1>
   MERCURE_JWT_ISSUER=https://<domain>
   MERCURE_JWT_AUDIENCE=https://<domain>/.well-known/mercure
   ```

5. Test: open a table in the browser. The network tab must show a request to
   `/.well-known/mercure` with status 200 that stays open. Then start a game
   with two humans and close the tab of one player: the other player sees
   "Verbindung weg" at that seat after at most 10 seconds.

The hub is licensed under the AGPL. Running it unchanged is allowed. Changes
to the hub itself would have to be published.

## Fallback: a webspace without long-running processes

A classic webspace (for example All-Inkl) runs PHP only per request. There is
no Mercure hub and no worker. The app can still work there, with polling
instead of Mercure. Real-time updates then arrive 1 to 2 seconds later.

What has to change:

1. **Updates by polling.** Each table gets a version number that goes up with
   every change. The browser asks every 1.5 to 2 seconds for this number and
   reloads the Turbo frame `table` only when the number changed. The question
   must be cheap: a small PHP file in `public/` without the Symfony kernel that
   reads the number from a file in `var/` and answers with the number or
   `304 Not Modified`. A full Symfony request on every poll costs 20 to 50 ms
   of CPU, the small file about 1 ms.
2. **Hand cards.** Without private Mercure topics, each browser gets its own
   view when it reloads the frame. The server already renders the table per
   viewer, so no secret data goes to the wrong player.
3. **Less load.** Poll only while the tab is visible
   (`document.visibilityState`), every 5 seconds in the lobby, and not at all
   after the end of a game.
4. **Remove Mercure:** `composer remove symfony/mercure-bundle`, delete
   `config/packages/mercure.yaml`, `.ddev/docker-compose.mercure.yaml`,
   `.ddev/nginx/mercure.conf`, `TableTopics`, `app:dev:publish` and
   `RealTimeTest`, and replace `turbo_stream_from()` in
   `game/show.html.twig` with the polling controller.

Clocks do not depend on the hosting: the time limit, bot moves and the grace
period of `ONLINE-03` are started by the browsers at the table, and the server
checks every deadline itself. A worker process is not needed on either
system.

5. **Connections (`ONLINE-03`).** Without a hub the app cannot ask which
   players are connected. Replace `MercureConnectionProbe` with a probe that
   counts a seat as connected when its browser polled in the last 20 seconds.
   The polling file of step 1 writes the time per seat into `var/`.

Shared hosting limits the PHP processes and the CPU time of an account. Ask
the provider for the limits of the tariff before the move.
