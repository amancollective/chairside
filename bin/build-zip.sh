#!/usr/bin/env bash
# Builds dist/chairside.zip: the plugin as people install it (no tests or dev files).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
rm -rf dist && mkdir -p dist/chairside
git archive --format=tar HEAD | tar -x -C dist/chairside
(cd dist && zip -qr chairside.zip chairside)
rm -rf dist/chairside
echo "Built dist/chairside.zip"
