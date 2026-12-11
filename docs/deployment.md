# Deployment

Miaumiau runs on Uberspace 7. GitHub Actions deploys it, started by hand. This
document describes the setup of the server, the secrets of the repository, a
deployment and a rollback. [hosting.md](hosting.md) lists the requirements and
the Mercure hub.

## How a deployment works

`.github/workflows/deploy.yml`, started in GitHub under Actions > Deploy >
Run workflow, for a branch or a tag:

1. The job `tests` runs all checks (`tests.yml`) with MariaDB 10.11, the
   version of the server. When a check fails, nothing is deployed.
2. The job `deploy` builds the app without the development packages
   (`composer install --no-dev`, `importmap:install`, `asset-map:compile`).
3. `rsync` copies the app over SSH into a new folder
   `/var/www/virtual/$USER/miaumiau/releases/<time>-<commit>` on the server. `deploy/rsync-exclude`
   lists what does not go to the server.
4. `deploy/activate.sh` runs on the server:
   - it links `.env.local` and `public/uploads` to `/var/www/virtual/$USER/miaumiau/shared`;
   - it builds the cache and runs the migrations;
   - it switches the link `/var/www/virtual/$USER/miaumiau/current` to the new release in one
     step, and restarts PHP;
   - it keeps the 5 newest releases.

The server needs no access to GitHub. A push to `main` runs only the tests.

The app lives in `/var/www/virtual/<account>/miaumiau`, not in the home
folder. Apache may enter `/var/www/virtual/<account>` (group `apache`), but
not `/home/<account>` (mode `drwx------`). A document root that links into the
home folder does not work: Apache cannot see the folder and serves `html`
instead.

Layout on the server:

```text
/var/www/virtual/<account>/miaumiau/
├── releases/<time>-<commit>/   one folder per deployment
├── shared/.env.local           secrets of the live system, never in git
├── shared/uploads/avatars/     uploaded avatar images
└── current -> releases/…       the live release
```

## Setup of the server (once)

The commands run on the server (`ssh <account>@<server>.uberspace.de`),
unless a step says otherwise. `<account>` is the name of the Uberspace
account, `<domain>` the subdomain of the game.

### 1. PHP and MariaDB

```bash
uberspace tools version list php
uberspace tools version use php 8.5
php -v
php -m | grep -E 'gd|intl|pdo_mysql'
mariadb --version
```

PHP 8.5 needs Uberspace 7.17 or later. `php -m` must list `gd`, `intl` and
`pdo_mysql`. The tests run with MariaDB 10.11, the version of the server in
December 2026. If the server gets another
version, change the image in `.github/workflows/tests.yml` and `serverVersion`
below.

### 2. Domain

```bash
uberspace web domain list
```

The subdomain must be in the list. If not: `uberspace web domain add <domain>`,
then the DNS records that the command prints, at the registrar.

### 3. Database

Uberspace 7 has one MariaDB user per account, with the name of the account.
The password is in `~/.my.cnf`. A database name starts with `<account>_`.

```bash
mariadb -e "CREATE DATABASE <account>_miaumiau CHARACTER SET utf8mb4"
grep password ~/.my.cnf
```

### 4. Folders and `.env.local`

```bash
mkdir -p /var/www/virtual/$USER/miaumiau/releases /var/www/virtual/$USER/miaumiau/shared/uploads/avatars
nano /var/www/virtual/$USER/miaumiau/shared/.env.local
chmod 600 /var/www/virtual/$USER/miaumiau/shared/.env.local
```

Content of `/var/www/virtual/$USER/miaumiau/shared/.env.local`. Two lines need a new random
secret: `APP_SECRET` and `MERCURE_JWT_SECRET`. Run `openssl rand -hex 32` once
for each of them, and put the output in place of the placeholder. Never use
the same value twice:

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=<new secret>
DEFAULT_URI=https://<domain>
DATABASE_URL="mysql://<account>:<password from ~/.my.cnf>@localhost:3306/<account>_miaumiau?serverVersion=10.11.9-mariadb&charset=utf8mb4"

MAILER_DSN=<smtp://user:password@host:587>
MAILER_SENDER="Miaumiau <address of the mailbox>"

MERCURE_URL=http://localhost:3000/.well-known/mercure
MERCURE_PUBLIC_URL=https://<domain>/.well-known/mercure
MERCURE_JWT_SECRET=<new secret, also used by the hub>
MERCURE_JWT_ISSUER=https://<domain>
MERCURE_JWT_AUDIENCE=https://<domain>/.well-known/mercure

SYMFONY_TRUSTED_PROXIES=127.0.0.1,::1

LEGAL_NAME="<first name and surname>"
LEGAL_ADDRESS="<street and number>, <postcode and town>"
LEGAL_EMAIL=<address that answers>
```

`SYMFONY_TRUSTED_PROXIES` trusts the proxy in front of Apache, so that the
login log gets the real IP address of a player, the login throttling counts
per player, and Symfony sees that the request came over HTTPS (the Mercure
cookie needs that). **Check** it after the first login: the login log in the
admin area must show your own address with the last block as 0, not
`127.0.0.0`. If it shows a private address such as `10.x.x.0`, use
`private_ranges` instead of `127.0.0.1,::1`.

Replace every placeholder in `<…>`, without the angle brackets. A value with
spaces needs quotes. Symfony cannot read the file while a placeholder is left,
and the deployment stops before the switch. This command must print nothing:

```bash
grep -n '<' /var/www/virtual/$USER/miaumiau/shared/.env.local
```

Without a mailbox yet, `MAILER_DSN=null://null` works: the app runs, but the
account mails do not arrive.

Passwords often contain characters such as `@`, `:` or `/`. In
`DATABASE_URL` and `MAILER_DSN` they must be URL-encoded, or Symfony stops with
"Malformed database connection URL". Make the two lines with these commands,
and copy their output into the file. The first reads the database password
from `~/.my.cnf`:

```bash
php -r '$c = parse_ini_file(getenv("HOME")."/.my.cnf", true, INI_SCANNER_RAW)["client"]; printf("DATABASE_URL=\"mysql://%s:%s@localhost:3306/%s_miaumiau?serverVersion=10.11.9-mariadb&charset=utf8mb4\"\n", rawurlencode($c["user"]), rawurlencode(trim($c["password"], "\"")), $c["user"]);'
```

```bash
 php -r 'printf("MAILER_DSN=\"smtp://%s:%s@%s:587\"\n", rawurlencode($argv[1]), rawurlencode($argv[2]), $argv[3]);' 'USER' 'PASSWORD' 'SERVER'
```

The space before the second command keeps the mail password out of the shell
history. Test the database connection in the newest release:

```bash
cd "$(ls -d /var/www/virtual/$USER/miaumiau/releases/*/ | sort | tail -n 1)" && php bin/console dbal:run-sql "SELECT 1"
```

The mail address in `MAILER_SENDER` must belong to the SMTP account, or the
mails land in spam.

### 5. Deploy key (on your computer)

A key only for GitHub Actions, without a passphrase, so that the workflow can
use it:

```bash
ssh-keygen -t ed25519 -N "" -C "miaumiau deploy" -f ~/.ssh/miaumiau_deploy
```

Add the public key on the server:

```bash
ssh <account>@<server>.uberspace.de 'cat >> ~/.ssh/authorized_keys' < ~/.ssh/miaumiau_deploy.pub
```

The host key of the server, for the secret `SSH_KNOWN_HOSTS`:

```bash
ssh-keyscan <server>.uberspace.de
```

Compare the fingerprints with the ones that Uberspace shows in its dashboard
or manual, before you trust them.

### 6. Secrets of the repository

GitHub > the repository > Settings > Secrets and variables > Actions >
New repository secret:

| Secret | Value |
|---|---|
| `SSH_HOST` | `<server>.uberspace.de` |
| `SSH_USER` | `<account>` |
| `SSH_PRIVATE_KEY` | the content of `~/.ssh/miaumiau_deploy` (the file without `.pub`) |
| `SSH_KNOWN_HOSTS` | the output of `ssh-keyscan` |

Keep `~/.ssh/miaumiau_deploy` private: whoever has it can log in to the
server. To lock GitHub out, remove its line from `~/.ssh/authorized_keys` on
the server.

### 7. First deployment

GitHub > Actions > Deploy > Run workflow > choose `main` or a tag > Run
workflow. After the deployment the link `/var/www/virtual/$USER/miaumiau/current` exists.

### 8. Document root

Uberspace 7 serves a domain from `/var/www/virtual/<account>/<domain>` if this
folder exists. Point it to the live release:

```bash
ln -s /var/www/virtual/$USER/miaumiau/current/public /var/www/virtual/$USER/<domain>
```

Uberspace 7 serves PHP with Apache. `public/.htaccess` sends every path that
is not a file to `index.php`.

### 9. Mercure hub, cron and first admin

- The Mercure hub: see [hosting.md](hosting.md#mercure-hub-on-uberspace).
- The cron job for the login log (`crontab -e`):

  ```text
  0 4 * * * cd /var/www/virtual/<account>/miaumiau/current && php bin/console app:login-log:prune --no-interaction
  ```

- Register in the browser, confirm the mail, then:

  ```bash
  cd /var/www/virtual/$USER/miaumiau/current && php bin/console app:user:role <email> admin
  ```

Then go through the checklist in
[hosting.md](hosting.md#before-the-launch).

## Rollback

Switch the link back to the previous release and restart PHP:

```bash
ls /var/www/virtual/$USER/miaumiau/releases
ln -sfn /var/www/virtual/$USER/miaumiau/releases/<previous release> /var/www/virtual/$USER/miaumiau/current
uberspace tools restart php
```

A rollback does not undo migrations. A release whose migrations removed or
renamed a column needs a new deployment with a fix instead.

## Logs

The app has no Monolog. Symfony writes warnings and errors to the error log
of PHP. Uberspace 7 writes the error logs of PHP and Apache only when they are
turned on:

```bash
uberspace web log php_error enable
uberspace web log apache_error enable
tail -n 20 ~/logs/webserver/*error*
```

An error 500 with the error page of Uberspace (not the German page of the
app) comes from Apache or from PHP before Symfony starts. The Apache log
names the cause, for example a rewrite loop in `public/.htaccess`.
