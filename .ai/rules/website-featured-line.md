---
paths:
  - 'app/Actions/Web/WebsiteFeaturedLine/**'
---

# Website Featured Line

## Automatic homepage banner takeover: 7 days from first watch, never during an A/B test
HELP-5338 (17 Dec 2026). websites:refresh_featured_lines (02:30 UTC) picks 8 in-stock lines per website (trending, seasonal = next 4 weeks last year, best sellers 28d, new products 28d) into website_featured_lines; pinned/removed rows are the webmaster's until their end date. CheckWebsiteHomepageBanners swaps the storefront's first `banner` block (others dropped) for the auto-banner per audience once the homepage and its banners were not published or confirmed for 7 days, counted from settings.homepage_banners.<out|in>.watched_since at the earliest, so a deploy never flips every site at once; one staff task per website to the shopkeeper or webmaster department, from 2 days before the switch. Note: every homepage untouched since the first nightly run still switches on the same night 7 days later, after its warning. A storefront in a running A/B test is never taken over and gets no task (it would change an arm mid-test). Pages showing lines are marked different when logged in (lines are per audience) so Varnish keeps two copies.
