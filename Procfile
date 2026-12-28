postdeploy: ./scripts/postdeploy.sh
web: /app/clamav/bin/start.sh & exec bin/run
worker:  /app/clamav/bin/start.sh & exec php bin/console messenger:consume async_priority_high async scheduler_health_check --time-limit=86400
clock: php bin/console messenger:consume scheduler_esabora --time-limit=86400
esabora: php bin/console messenger:consume async_esabora --time-limit=86400
