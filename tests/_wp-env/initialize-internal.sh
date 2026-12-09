#!/bin/bash

PLUGIN_SLUG=$1;
MODE=$2;
# Print the script name.
echo "Running " $(basename "$0") " for " $PLUGIN_SLUG;

# The scripts are mapped one level above the webroot so they are not web-servable.
SCRIPT_DIR="$(dirname "$0")"

# In CI the plugin is not mounted from the working directory; install the zip
# initialize-external.sh copied into the mapped setup directory. The filename carries the version,
# so echoing it records exactly which build the tests ran against.
if [ "$MODE" = "ci" ]; then
  PLUGIN_ZIP=$(ls -t "$SCRIPT_DIR/$PLUGIN_SLUG".*.zip 2>/dev/null | head -n 1)
  if [ -z "$PLUGIN_ZIP" ]; then
    echo "No $PLUGIN_SLUG zip found in $SCRIPT_DIR" >&2
    exit 1
  fi
  echo "Installing $PLUGIN_SLUG from $(basename "$PLUGIN_ZIP")"
  wp plugin install "$PLUGIN_ZIP" --force --activate
fi

if [ ! -d "/var/www/html/wp-content/uploads" ]; then
  echo "Creating wp-content/uploads directory";
  mkdir /var/www/html/wp-content/uploads || true;
  chmod a+w /var/www/html/wp-content/uploads;
fi

echo "Maybe update WordPress core database"
wp core update-db

# These plugins must never be activated, rather than activated and then deactivated. On a new site
# `wp plugin deactivate` silently does nothing: it fires `admin_init`, where plugins activated moments
# earlier (GiveWP, for one) redirect to their onboarding screen and exit, so the command prints
# nothing, exits 0 and leaves the plugin active.
#
# wp-super-cache serves stale pages, which breaks the autologin E2E assertions.
EXCLUDED_PLUGINS="wp-super-cache"

# Query Monitor reports each PHP error in a response header. On a new PHP version the other plugins'
# deprecation notices push REST responses past Node's 16 KB header limit, and Playwright's requests
# fail with "Parse Error: Header overflow". It stays active locally, where it is useful for browsing.
if [ "$MODE" = "ci" ]; then
  EXCLUDED_PLUGINS="$EXCLUDED_PLUGINS,query-monitor"
fi

echo "wp plugin activate --all --exclude=$EXCLUDED_PLUGINS"
wp plugin activate --all --exclude="$EXCLUDED_PLUGINS"

# For a site made before wp-super-cache was excluded above.
echo "Deactivating wp-super-cache because its caching breaks assertions."
wp plugin deactivate wp-super-cache

echo "Set up pretty permalinks for REST API."
wp rewrite structure /%year%/%monthnum%/%postname%/ --hard;

echo "Adding pages"
if [[ '[]' == $(wp post list --name="Blocks Checkout" --post_type="page" --format=json) ]]; then
  echo "Adding the WooCommerce Block Checkout page";
  wp post create --post_type=page --post_title="Blocks Checkout" --post_status=publish \
    --post_content="$(cat "$SCRIPT_DIR/blocks-checkout-post-content.txt")";
fi

if [[ '[]' == $(wp post list --name="Shortcode Checkout" --post_type=page --format=json) ]]; then
  echo "Adding the WooCommerce Shortcode Checkout page";
  wp post create --post_type=page --post_title="Shortcode Checkout" --post_status=publish \
    --post_content="$(cat "$SCRIPT_DIR/shortcode-checkout-post-content.txt")";
fi

# https://sarathlal.com/create-shipping-zone-and-add-shippig-method-in-to-shipping-zone-using-wp-cli-wordpress/
echo "Configuring WooCommerce shipping"
# `wp wc` requires an authenticated user.
if [[ '[]' == $(wp wc shipping_zone_method list 0 --user=1 --format=json) ]]; then
  echo "Adding free shipping";
  wp wc shipping_zone_method create 0 --user=1 --method_id="free_shipping";
fi

if [[ '[]' == $(wp wc product list --user=1 --format=json) ]]; then
  echo "Adding WooCommerce \"Test Product\""
  wp wc product create --user=1 --name="Test Product" --type=simple --regular_price=100 --status=publish
fi

echo "Maybe updating WooCommerce database";
wp wc update

# Otherwise the storefront returns the "coming soon" page to every request.
echo "Disabling WooCommerce comming-soon";
wp option set woocommerce_coming_soon no

# Don't let the block editor's welcome guide cover the UI the E2E tests click on.
echo "Disabling block editor welcome guide";
wp user meta update 1 wp_persisted_preferences '{"core/edit-post":{"welcomeGuide":false}}' --format=json

# Create customer for WooCommerce e2e tests
echo "Creating WooCommerce user customer.username, customer.password"
if [[ '[]' == $(wp user list --login=customer.username --format=json) ]]; then
  wp user create customer.username customer.username@example.org --user_pass=customer.password
fi
