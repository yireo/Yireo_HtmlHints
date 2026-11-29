#!/bin/bash
# Install the fixture module Yireo_HtmlHintsTestFixture, needed by the Playwright tests (never in production)
set -e
MODULE_DIR=$(cd "$(dirname "$(readlink -f "$0")")" && pwd)

composer config repositories.yireo-html-hints-test-fixture path "$MODULE_DIR/Fixture/HtmlHintsTestFixture"
composer show yireo/magento2-html-hints-test-fixture >/dev/null 2>&1 \
  || composer require -n -- yireo/magento2-html-hints-test-fixture:@dev
bin/magento module:enable Yireo_HtmlHintsTestFixture
