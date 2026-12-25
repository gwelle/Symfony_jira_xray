
#!/bin/bash

# 1. Nettoyer le cache Symfony
APP_ENV=e2e php bin/console cache:clear || exit 1

# 2. Lancer tous les services en parallèle
APP_ENV=e2e symfony serve --port=8003  &
APP_ENV=e2e php bin/console messenger:consume async --time-limit=90000 --memory-limit=128M -vv &
psql sf_e2e &
mailhog &

# 3. Attendre les processus
wait