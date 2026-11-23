<?php

return [
    /*
     * Item Quality publish gate (FR-Q6, FR-Q7).
     *
     * true  = Item Quality: an item reaches the website only after review and approval by someone who did not
     *         edit it, and only while it has no error-level issues.
     * false = Sors baseline: ticking "Available online" publishes the item immediately. Kept so the evaluation
     *         can run both modes on the same data.
     */
    'publish_gate' => (bool) env('QUALITY_PUBLISH_GATE', true),

    /*
     * Sensitive changes (FR-Q7, FR-Q8). Only enforced while the publish gate is on (Item Quality mode).
     * A selling-price change bigger than this percentage waits for approval by someone else; null switches it off.
     * Every price or status change needs a written reason either way.
     */
    'price_approval_percent' => env('QUALITY_PRICE_APPROVAL_PERCENT', 20),
];
