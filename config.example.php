<?php
// Copy to config.local.php in the project root, next to the api/ folder
// (it is git-ignored). Environment variables override these values.
return [
    'API_KEYS'             => 'key_one,key_two',   // comma separated; leave empty for open (rate-limited) mode
    'RAPIDAPI_PROXY_SECRET'=> '',                  // optional
    'ALLOWED_ORIGINS'      => '*',                 // or: https://example.com,https://app.example.com
    'RATE_LIMIT'           => 30,                  // requests per window (0 = off)
    'RATE_WINDOW'          => 60,                  // seconds
    'TRUST_PROXY'          => '0',                 // set '1' behind Cloudflare/nginx to use X-Forwarded-For
];
