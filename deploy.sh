#!/bin/bash

SOURCE="$HOME/Sites/dev.cms-oop.com/"
TARGET="$HOME/Sites/dev.h-and-d.eu/"

if [ ! -d "$SOURCE" ] || [ ! -d "$TARGET" ]; then
    echo "FEHLER: Quell- oder Zielverzeichnis nicht gefunden."
    exit 1
fi

MODE="${1:---dry-run}"

if [ "$MODE" != "--dry-run" ] && [ "$MODE" != "--live" ]; then
    echo "Verwendung: ./deploy.sh [--dry-run|--live]"
    exit 1
fi

echo "CMS-OOP Synchronisierung"
echo "Quelle: $SOURCE"
echo "Ziel:   $TARGET"
echo ""

OPTIONS=(-av --itemize-changes)

if [ "$MODE" = "--dry-run" ]; then
    OPTIONS+=(--dry-run)
    echo "VORSCHAU: Es werden keine Dateien verändert."
else
    echo "ACHTUNG: Dateien werden jetzt übertragen."
fi

rsync "${OPTIONS[@]}" \
    --exclude='.env' \
    --exclude='.git/' \
    --exclude='.history/' \
    --exclude='.dev/' \
    --exclude='.DS_Store' \
    --exclude='.vscode/' \
    --exclude='logs/' \
    --exclude='var/' \
    --exclude='vendor/' \
    --exclude='deploy.sh' \
    "$SOURCE" "$TARGET"

echo ""
echo "Synchronisierung beendet."
