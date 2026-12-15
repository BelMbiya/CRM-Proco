#!/usr/bin/env bash
# Latence de la pile locale à travers Nginx : p50 / p95 / max sur N requêtes séquentielles, puis
# débit sous 50 requêtes concurrentes. Usage : bash deploy/local/bench.sh [N]
N=${1:-200}
measure() {
  local label=$1 url=$2
  for _ in $(seq 1 "$N"); do
    curl -s -o /dev/null -w '%{time_total}\n' "http://127.0.0.1$url"
  done | sort -n | awk -v label="$label" '{ t[NR] = $1 * 1000 } END {
    printf "%-16s p50 %6.1f ms   p95 %6.1f ms   max %6.1f ms   (%d req.)\n",
      label, t[int(NR * 0.50)], t[int(NR * 0.95)], t[NR], NR }'
}
measure "/up" "/up"
measure "/v1/branding" "/v1/branding"

start=$(date +%s.%N)
seq 1 500 | xargs -P 50 -I{} curl -s -o /dev/null http://127.0.0.1/v1/branding
end=$(date +%s.%N)
awk -v s="$start" -v e="$end" 'BEGIN { printf "500 req. /v1/branding, 50 en parallèle : %.2f s → %.0f req/s\n", e - s, 500 / (e - s) }'
