<?php

// Passkey (WebAuthn) relying-party settings. The only place WEBAUTHN_* is read (D-003).
return [
    'rp_id' => env('WEBAUTHN_RP_ID'),
    'rp_name' => env('WEBAUTHN_RP_NAME', 'Canonizer'),
    'origin' => env('WEBAUTHN_ORIGIN'),
];
