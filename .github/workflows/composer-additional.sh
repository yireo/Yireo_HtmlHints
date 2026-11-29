# The Playwright tests need the fixture module Yireo_HtmlHintsTestFixture, which exposes the application mode
case "${GITHUB_JOB:-$CI_JOB_NAME}" in playwright*)
  composer config repositories.local-source path /tmp/magento/package-source
  composer config repositories.local-source-fixture path /tmp/magento/package-source/Fixture/HtmlHintsTestFixture
  composer require -n -- yireo/magento2-html-hints:@dev yireo/magento2-html-hints-test-fixture:@dev
  ;;
esac
