#!/bin/bash
# A Kimai with the plugin in it: install.sh <version of Kimai> <folder of the plugin> <its name>
# The database is MariaDB on port 3306, with root and the password "kimai".
set -eu
curl -sSL --retry 3 --max-time 90 "https://github.com/kimai/kimai/archive/$1.tar.gz" | tar -xz
mv kimai-* site
cat > site/.env.local <<END
APP_ENV=prod
APP_SECRET=only-for-tests
DATABASE_URL=mysql://root:kimai@127.0.0.1:3306/kimai?charset=utf8mb4&serverVersion=10.11.6-MariaDB
MAILER_FROM=kimai@example.com
MAILER_URL=smtp://127.0.0.1:1025
END
cat > site/config/packages/local.yaml <<END
kimai:
    permissions:
        roles:
            ROLE_TEAMLEAD: ['view_customer_domains']
END
cd site
# The versions a release was made with, whatever was found in them since.
composer config --no-plugins policy.advisories.block false 2> /dev/null || true
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
bin/console kimai:install -n --quiet
mkdir -p "var/plugins/$3"
git -C "$2" archive HEAD | tar -x -C "var/plugins/$3"
! ls -a "var/plugins/$3" | grep -E '^(tests|\.git.*)$'
bin/console kimai:reload --env=prod --no-interaction --quiet
bin/console kimai:user:create admin admin@example.com ROLE_SUPER_ADMIN Test-only-password-1 --quiet
bin/console kimai:user:create lead lead@example.com ROLE_ADMIN Test-only-password-1 --quiet
bin/console kimai:user:create teamlead teamlead@example.com ROLE_TEAMLEAD Test-only-password-1 --quiet
bin/console kimai:user:create worker worker@example.com ROLE_USER Test-only-password-1 --quiet
# The questions a new person is asked first are not what is tested.
mysql -h 127.0.0.1 -u root -pkimai kimai -e "INSERT INTO kimai2_user_preferences (user_id, name, value) SELECT id, '__wizards__', 'intro,profile' FROM kimai2_users"
bin/console kimai:version
