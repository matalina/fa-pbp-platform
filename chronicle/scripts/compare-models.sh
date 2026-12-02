#!/usr/bin/env bash
# Run one thread through several local models and record timings.
#   scripts/compare-models.sh 1006
# Each model's output goes to output/compare/<slug>/. The usual service model is restored at the end.
set -uo pipefail
cd "$(dirname "$0")/.."
TID="${1:-1006}"
LMS="$HOME/.lmstudio/bin/lms"
RESULTS="output/compare/timings.txt"
mkdir -p output/compare

run_model() { # model-key slug load-args...
  local key="$1" slug="$2"; shift 2
  echo "=== $key ($slug)" | tee -a "$RESULTS"
  "$LMS" unload --all >/dev/null 2>&1; sleep 3
  if ! "$LMS" load "$key" "$@" -y >/dev/null 2>&1; then
    echo "  load failed" | tee -a "$RESULTS"; return
  fi
  echo "  VRAM after load: $(nvidia-smi --query-gpu=memory.used --format=csv,noheader)" | tee -a "$RESULTS"
  local start=$(date +%s)
  LLM_MODEL="$key" OUT_DIR="output/compare/$slug" DEBUG_RAW=1 \
    npx tsx src/summarize-thread.ts "$TID" 2>&1 | grep -v globalignore > "output/compare/$slug.log"
  echo "  total: $(( ($(date +%s) - start) / 60 )) min $(( ($(date +%s) - start) % 60 )) s" | tee -a "$RESULTS"
  grep -E 'Chunk|Events:|Done in|cap|MISSING|bad JSON' "output/compare/$slug.log" | sed 's/^/  /' >> "$RESULTS"
}

date | tee "$RESULTS"
# Small models fit entirely on the 8 GB card.
run_model google/gemma-4-e4b gemma4-e4b -c 16384 --gpu max --parallel 1
run_model qwen/qwen3.5-9b qwen35-9b -c 16384 --gpu max --parallel 1
# Baseline: the current service model, same no-thinking settings, from scratch.
run_model google/gemma-4-26b-a4b gemma4-26b -c 65536 --gpu 0.3 --parallel 1

# Restore the service's usual model.
"$LMS" unload --all >/dev/null 2>&1; sleep 3
"$HOME/.local/bin/lmstudio-service" start >/dev/null 2>&1 && echo "service model restored" | tee -a "$RESULTS"
date | tee -a "$RESULTS"
