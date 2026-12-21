#!/bin/bash
# Run this inside the Slotly-core folder (where package.json is).
set -e
[ -f package.json ] || { echo "Run this inside Slotly-core (package.json not found)"; exit 1; }
rm -f LICENSE
npm run build
echo "Done. Update applied."
