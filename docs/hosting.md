# Hosting

The live system of Miaumiau will run on [Uberspace](https://uberspace.de) 7.
This document lists what the live system needs, the Mercure hub on Uberspace,
the checklist before the launch, and
how to change the app if it ever has to run on a classic webspace without
long-running processes (for example All-Inkl).

Items marked **Check** were not confirmed for the current Uberspace version
when this document was written. Check them before the first deployment and
update this document.

## Requirements of the live system

| Requirement | Why | Uberspace |
|---|---|---|
| PHP 8.4 or later, extensions `gd`, `intl`, `pdo_mysql` | Symfony 8.2, avatar images, translations, database | Up to 8.5 since Uberspace 7.17 |
| MariaDB or MySQL | Games, accounts, login log | MariaDB 10.11 (the manual still says 10.6). The tests in GitHub Actions use the same version |
| A long-running process | The Mercure hub keeps the connections of the browsers open | supervisord (`~/etc/services.d/`) |
| The subscription API of the hub (directive `subscriptions`) | The app asks the hub which players are connected (`ONLINE-03`) | Part of the hub, see below |
| A path of the app forwarded to the hub | The browser reaches the hub at `/.well-known/mercure` on the address of the app | Web backends (`uberspace web backend set`) |
| SSH | Deployment with `rsync`, migrations, `app:user:role` | Yes |
| Apache rewrites | Every path that is not a file goes to `index.php` | `public/.htaccess` |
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

[deployment.md](deployment.md) describes the setup of the server step by
step, the secrets for GitHub Actions, a deployment and a rollback.

## Before the launch

- [ ] Every **Check** in this document and in `deployment.md` is answered.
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

The hub is the Caddy build of the
[Mercure releases](https://github.com/dunglas/mercure/releases), version
1.1.8 as in DDEV. `deploy/mercure/Caddyfile` has its settings. `deploy/mercure/run.sh`
starts it with the values of `shared/.env.local`: the port of `MERCURE_URL`,
`MERCURE_JWT_SECRET`, `MERCURE_JWT_ISSUER` and `MERCURE_JWT_AUDIENCE`. The
secret is in one place only. The admin API of Caddy is off, because its port
2019 is shared by all accounts of the server.

The commands run on the server.

1. Check that the port of `MERCURE_URL` is free. All accounts of the server
   share the ports. No output means free:

   ```bash
   ss -tln | grep ':3000 '
   ```

   If the port is taken, choose another one between 1024 and 65535, and change
   it in `MERCURE_URL` of `shared/.env.local`.
2. Download the hub:

   ```bash
   mkdir -p ~/mercure && cd ~/mercure
   curl -fsSL -o mercure.tar.gz https://github.com/dunglas/mercure/releases/download/v1.1.8/mercure_Linux_x86_64.tar.gz
   tar xzf mercure.tar.gz && rm mercure.tar.gz
   ./mercure version
   ```

3. Run the hub as a service. Write `~/etc/services.d/mercure.ini`, with the
   name of the account in place of `<account>`:

   ```ini
   [program:mercure]
   command=/var/www/virtual/<account>/miaumiau/current/deploy/mercure/run.sh
   autostart=yes
   autorestart=yes
   startsecs=10
   ```

   ```bash
   supervisorctl reread
   supervisorctl update
   supervisorctl status mercure
   ```

   The status must be `RUNNING`. If not: `supervisorctl tail mercure stderr`.
4. Forward the path to the hub, only for the domain of the game:

   ```bash
   uberspace web backend set <domain>/.well-known/mercure --http --port 3000
   uberspace web backend list
   ```

5. Test: open a table in the browser. The network tab must show a request to
   `/.well-known/mercure` with status 200 that stays open. Then start a game
   with two humans and close the tab of one player: the other player sees
   "Verbindung weg" at that seat after at most 10 seconds.

After a change of `deploy/mercure/` or of the Mercure variables in
`.env.local`, restart the hub: `supervisorctl restart mercure`. A deployment
does not restart it.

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
