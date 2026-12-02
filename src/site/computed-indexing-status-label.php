<?php
// ==========================================================
// Plugins :: zeimoto :: Compute :: Site :: computedIndexingStatusLabel
// ==========================================================
//
// Exposes the site's indexing state as a translated Panel label
// for blueprint queries. The plugin owns both words, so they
// always change language together.
//
// ==========================================================

declare(strict_types=1);

use Kirby\Toolkit\I18n;

return [
  "computedIndexingStatusLabel" => function (): string {
    return $this->kirby()->option("zeimoto.compute.indexing") && $this->indexingStatus()->toBool()
      ? I18n::translate("zeimoto-compute.indexing-status.enabled")
      : I18n::translate("zeimoto-compute.indexing-status.disabled");
  },
];
