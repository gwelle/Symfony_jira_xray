
#!/bin/bash

# 1. Nettoyer le cache Symfony
APP_ENV=perf php bin/console cache:clear || exit 1

# 2. Lancer tous les services en parallèle
APP_ENV=perf symfony serve --port=8002 --no-tls  &

# 3. Attendre les processus
wait

# Recommandation : Lancer mailhog et psql_test dans des terminaux indépendants
