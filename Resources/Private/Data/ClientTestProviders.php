<?php

declare(strict_types=1);

/*
 * Testing services the client tests module names, with what their own pages said on the day given
 * in "readOn" (sources: plan of the extension, section 10). A price is only shown together with that
 * day. Check the provider's page before you rely on a figure, and update both together.
 *
 * Texts: clienttests.xlf, "provider.<id>.facts" and "provider.<id>.payment".
 */
return [
    [
        'id' => 'inspect',
        'name' => 'Mailgun Inspect (Email on Acid)',
        // The plan could not verify the founding year, so none is shown.
        'since' => '',
        'price' => 'USD 99',
        'plan' => 'Basic',
        'readOn' => '2026-12-19',
        'url' => 'https://www.emailonacid.com/pricing/',
        'recommended' => true,
    ],
    [
        'id' => 'litmus',
        'name' => 'Litmus',
        'since' => '2005',
        // Not published: the pricing page leads to a contact form.
        'price' => '',
        'plan' => '',
        'readOn' => '2026-12-19',
        'url' => 'https://www.litmus.com/pricing',
        'recommended' => false,
    ],
];
