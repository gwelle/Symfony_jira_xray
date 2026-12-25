
#!/bin/bash

# 1. Nettoyer le cache Symfony
APP_ENV=dev php bin/console cache:clear || exit 1

# 2. Lancer tous les services en parallèle
APP_ENV=dev symfony serve --port=8000  &
APP_ENV=dev php bin/console messenger:consume async --time-limit=90000 --memory-limit=128M -vv &
psql sf_dev &
mailhog &

# 3. Attendre les processus
wait