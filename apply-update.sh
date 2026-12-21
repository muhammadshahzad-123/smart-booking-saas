#!/bin/bash
set -e
[ -f package.json ] || { echo "Run inside Slotly-core"; exit 1; }
npm run build
echo Done
