#!/usr/bin/env bash
# Contrôle de la pile locale : attend l'API (démarrage à froid des workers), puis mesure.
# Usage : sudo bash deploy/local/check.sh
for n in $(seq 1 90); do
  ss -ltn | grep -q '127.0.0.1:8000 ' && break
  sleep 2
done
echo "API à l'écoute après ~$((n * 2)) s"
for i in 1 2 3 4 5 6 7 8; do
  curl -s -o /dev/null -w "localhost/up → %{http_code} en %{time_total}s\n" http://127.0.0.1/up
done
curl -s -o /dev/null -w "localhost/v1/branding → %{http_code} en %{time_total}s\n" http://127.0.0.1/v1/branding
curl -s -o /dev/null -w "localhost/connexion → %{http_code} en %{time_total}s\n" http://127.0.0.1/connexion
supervisorctl status
for s in postgresql@17-main pgbouncer redis-server nginx supervisor; do printf '%-22s %s\n' "$s" "$(systemctl is-active "$s")"; done
