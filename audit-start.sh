#!/bin/sh
set -eu
umask 077
printf '%s' "$GCP_KEY_JSON" > /run/audit-google.json
chown www-data:www-data /run/audit-google.json
unset GCP_KEY_JSON
umask 022
exec apache2-foreground
