#!/bin/sh
set -e

# Patch presence-channel.js to guard against undefined member on leave
PRESENCE_CHANNEL="/usr/local/lib/node_modules/laravel-echo-server/dist/channels/presence-channel.js"
if [ -f "$PRESENCE_CHANNEL" ]; then
    # Fix 1: members.filter(function (m) { return m.socketId != member.socketId; })
    # Guard against undefined 'm' and undefined 'member' when member is already removed
    sed -i 's/members = members.filter(function (m) { return m.socketId != member.socketId; });/members = members.filter(function (m) { return m \&\& member \&\& m.socketId != member.socketId; });/' "$PRESENCE_CHANNEL"

    # Fix 2: delete member.socketId;
    # Guard against undefined 'member' when member is already removed
    sed -i 's/delete member.socketId;/if (member) { delete member.socketId; }/' "$PRESENCE_CHANNEL"

    echo "Patched presence-channel.js"
fi

# Runtime config and lock live on tmpfs (see docker-compose-prod.yml), not in the image layer.
CONFIG_DIR=/tmp/laravel-echo-server
mkdir -p "$CONFIG_DIR"
envsubst < /app/laravel-echo-server.json > "$CONFIG_DIR/laravel-echo-server.json"
rm -f "$CONFIG_DIR/laravel-echo-server.lock"

cd "$CONFIG_DIR"
exec laravel-echo-server start --force