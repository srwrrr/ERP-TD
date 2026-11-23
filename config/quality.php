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
];
