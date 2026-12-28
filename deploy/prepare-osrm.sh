#!/usr/bin/env bash
set -euo pipefail

# Downloads the Sri Lanka OpenStreetMap extract from Geofabrik and prepares
# OSRM MLD routing data inside deploy/osrm-data/.
# Run once on the VPS before running deploy.sh.

cd "$(dirname "$0")"
DATA_DIR="$(pwd)/osrm-data"
OSRM_IMAGE="ghcr.io/project-osrm/osrm-backend:latest"
PBF_URL="https://download.geofabrik.de/asia/sri-lanka-latest.osm.pbf"
PBF_FILE="sri-lanka-latest.osm.pbf"
BASE_FILE="sri-lanka-latest.osrm"

mkdir -p "$DATA_DIR"

if [ ! -f "$DATA_DIR/$PBF_FILE" ]; then
  echo "Downloading Sri Lanka OSM extract..."
  curl -fL "$PBF_URL" -o "$DATA_DIR/$PBF_FILE"
else
  echo "$PBF_FILE already exists, skipping download."
fi

echo "Extracting OSRM road graph (this can take a few minutes)..."
docker run --rm --platform linux/amd64 -t -v "$DATA_DIR:/data" "$OSRM_IMAGE" \
  osrm-extract -p /opt/car.lua "/data/$PBF_FILE"

echo "Partitioning..."
docker run --rm --platform linux/amd64 -t -v "$DATA_DIR:/data" "$OSRM_IMAGE" \
  osrm-partition "/data/$BASE_FILE"

echo "Customizing..."
docker run --rm --platform linux/amd64 -t -v "$DATA_DIR:/data" "$OSRM_IMAGE" \
  osrm-customize "/data/$BASE_FILE"

echo "Done! OSRM files are ready in $DATA_DIR"
