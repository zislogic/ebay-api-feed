#!/bin/bash
# Regenerate eBay Feed API client from OpenAPI spec
# Requires: brew install openapi-generator

set -e

SPEC_URL="https://developer.ebay.com/api-docs/master/sell/feed/openapi/3/sell_feed_v1_oas3.json"
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
OUT_DIR="$SCRIPT_DIR/src/Generated"
TMP_DIR="$SCRIPT_DIR/tmp-generated"

echo "Generating eBay Feed API client..."

rm -rf "$TMP_DIR" "$OUT_DIR"
mkdir -p "$OUT_DIR"

openapi-generator generate \
  -i "$SPEC_URL" \
  -g php \
  -o "$TMP_DIR" \
  --additional-properties=invokerPackage=Zislogic\\Ebay\\Api\\Feed\\Generated,variableNamingConvention=camelCase,composerPackageName=zislogic/ebay-api-feed,developerOrganization=Zislogic,srcBasePath=src

cp -r "$TMP_DIR/src/"* "$OUT_DIR/"
rm -rf "$TMP_DIR"

# Fix: openapi-generator produces duplicate $contentType parameters in some API files.
# This is a known bug where a Content-Type header param conflicts with the generator's
# own $contentType parameter. Remove the duplicate from function signatures and calls.
echo "Applying \$contentType fix..."
find "$OUT_DIR/Api" -name "*.php" -exec sed -i '' 's/, \$contentType, / , /g' {} \;
find "$OUT_DIR/Api" -name "*.php" -exec sed -i '' 's/(\$contentType, /(/g' {} \;

echo "Done. Generated files in $OUT_DIR"
