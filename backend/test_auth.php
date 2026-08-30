#!/usr/bin/env php
<?php

/**
 * Test LinkedIn Authentication
 * 
 * Usage:
 *   php test_auth.php your-email@example.com your-password
 */

require_once __DIR__ . '/vendor/autoload.php';

use App\LinkedInAuth;
use App\CookieCache;

if ($argc < 3) {
    echo "Usage: php test_auth.php <email> <password>\n";
    echo "Example: php test_auth.php user@example.com mypassword\n";
    exit(1);
}

$email = $argv[1];
$password = $argv[2];

echo "LinkedIn Authentication Test\n";
echo "============================\n\n";

try {
    echo "1. Attempting to authenticate with LinkedIn...\n";
    echo "   Email: {$email}\n\n";

    $auth = new LinkedInAuth();
    $cookies = $auth->authenticate($email, $password);

    echo "✓ Authentication successful!\n\n";
    echo "Cookies obtained:\n";
    echo "  li_at: " . substr($cookies['li_at'], 0, 30) . "...\n";
    echo "  JSESSIONID: " . substr($cookies['JSESSIONID'], 0, 30) . "...\n\n";

    echo "2. Validating cookies...\n";
    $isValid = LinkedInAuth::validateCookies($cookies['li_at'], $cookies['JSESSIONID']);
    
    if ($isValid) {
        echo "✓ Cookies are valid and working!\n\n";
    } else {
        echo "✗ Cookies validation failed\n\n";
        exit(1);
    }

    echo "3. Testing cookie cache...\n";
    $cache = new CookieCache();
    $cache->set($cookies);
    echo "✓ Cookies cached successfully\n\n";

    $cachedCookies = $cache->get();
    if ($cachedCookies) {
        echo "✓ Retrieved cookies from cache\n\n";
    } else {
        echo "✗ Failed to retrieve cached cookies\n\n";
        exit(1);
    }

    echo "============================\n";
    echo "All tests passed! 🎉\n\n";
    echo "You can now use these in your .env file:\n";
    echo "LINKEDIN_EMAIL={$email}\n";
    echo "LINKEDIN_PASSWORD=<your-password>\n\n";
    echo "Or use the cookies directly:\n";
    echo "LINKEDIN_LI_AT={$cookies['li_at']}\n";
    echo "LINKEDIN_JSESSIONID={$cookies['JSESSIONID']}\n";

} catch (\Exception $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}
