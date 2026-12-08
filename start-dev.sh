
#!/bin/bash

# 1. Nettoyer le cache Symfony
php bin/console cache:clear || exit 1

# 2. Lancer tous les services en parallèle
symfony serve &
php bin/console messenger:consume async --time-limit=90000 --memory-limit=128M -vv &
psql sf_dev &
mailhog &

# 3. Attendre les processus
wait