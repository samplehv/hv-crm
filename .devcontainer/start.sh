#!/usr/bin/env bash
# Starts the CRM each time the Codespace starts. Open the "Ports" tab -> port 8000.
cd "$(dirname "$0")/.."
pkill -f "artisan serve" 2>/dev/null || true
setsid nohup php artisan serve --host=0.0.0.0 --port=8000 > /tmp/hv-crm-serve.log 2>&1 < /dev/null &
echo "HV CRM starting on port 8000"
