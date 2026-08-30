<?php

namespace App;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Cookie\SetCookie;
use GuzzleHttp\Exception\GuzzleException;

/**
 * LinkedIn Authentication
 * 
 * Authenticates with LinkedIn using email/password to retrieve cookies
 * that can be used for Voyager API requests.
 * 
 * Based on the Python linkedin-api authentication flow:
 * https://github.com/tomquirk/linkedin-api/blob/master/linkedin_api/linkedin.py
 */
class LinkedInAuth
{
    private Client $client;
    private CookieJar $cookieJar;
    private ?string $liAtCookie = null;
    private ?string $jsessionId = null;

    public function __construct()
    {
        $this->cookieJar = new CookieJar();
        $this->client = new Client([
            'timeout' => 30,
            'verify' => true,
            'http_errors' => false,
            'cookies' => $this->cookieJar,
        ]);
    }

    /**
     * Authenticate with LinkedIn using email and password
     * 
     * @param string $email LinkedIn account email
     * @param string $password LinkedIn account password
     * @return array ['li_at' => string, 'JSESSIONID' => string]
     * @throws \Exception
     */
    public function authenticate(string $email, string $password): array
    {
        // Step 1: Get the login page to obtain CSRF token
        $csrfToken = $this->getCSRFToken();
        
        if (!$csrfToken) {
            throw new \Exception('Failed to obtain CSRF token from LinkedIn');
        }

        // Step 2: Perform login
        $this->performLogin($email, $password, $csrfToken);

        // Step 3: Extract cookies
        $this->extractCookies();

        if (!$this->liAtCookie) {
            throw new \Exception('Authentication failed: Could not retrieve li_at cookie. Check credentials.');
        }

        if (!$this->jsessionId) {
            throw new \Exception('Authentication failed: Could not retrieve JSESSIONID cookie.');
        }

        return [
            'li_at' => $this->liAtCookie,
            'JSESSIONID' => $this->jsessionId,
        ];
    }

    /**
     * Get CSRF token from LinkedIn login page
     */
    private function getCSRFToken(): ?string
    {
        try {
            $response = $this->client->get('https://www.linkedin.com/login', [
                'headers' => [
                    'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.9',
                ],
            ]);

            if ($response->getStatusCode() !== 200) {
                error_log("Failed to load login page. Status: " . $response->getStatusCode());
                return null;
            }

            $body = (string) $response->getBody();
            
            // Save for debugging
            file_put_contents('/tmp/linkedin_login_page.html', $body);
            
            // Extract CSRF token from the page - try multiple patterns
            
            // Pattern 1: Look for input field with name="loginCsrfParam"
            if (preg_match('/<input[^>]+name="loginCsrfParam"[^>]+value="([^"]+)"/', $body, $matches)) {
                error_log("Found CSRF token using pattern 1");
                return $matches[1];
            }

            // Pattern 2: Look for it in reverse order
            if (preg_match('/<input[^>]+value="([^"]+)"[^>]+name="loginCsrfParam"/', $body, $matches)) {
                error_log("Found CSRF token using pattern 2");
                return $matches[1];
            }

            // Pattern 3: Look in JavaScript
            if (preg_match('/loginCsrfParam["\']?\s*[:=]\s*["\']([^"\']+)/', $body, $matches)) {
                error_log("Found CSRF token using pattern 3");
                return $matches[1];
            }

            // Pattern 4: Look for data-id or data-csrf attributes
            if (preg_match('/data-csrf["\']?\s*[:=]\s*["\']([^"\']+)/', $body, $matches)) {
                error_log("Found CSRF token using pattern 4");
                return $matches[1];
            }

            // Pattern 5: csrfToken in JSON
            if (preg_match('/"csrfToken"\s*:\s*"([^"]+)"/', $body, $matches)) {
                error_log("Found CSRF token using pattern 5 (JSON)");
                return $matches[1];
            }

            // Pattern 6: Try to get from cookies
            foreach ($this->cookieJar as $cookie) {
                if ($cookie->getName() === 'JSESSIONID') {
                    error_log("Using JSESSIONID as CSRF token");
                    return $cookie->getValue();
                }
            }

            error_log("Could not find CSRF token in login page. Check /tmp/linkedin_login_page.html");
            return null;

        } catch (\Exception $e) {
            error_log("Error getting CSRF token: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Perform the login request
     */
    private function performLogin(string $email, string $password, string $csrfToken): void
    {
        try {
            $response = $this->client->post('https://www.linkedin.com/uas/authenticate', [
                'headers' => [
                    'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    'Accept' => 'application/json',
                    'Accept-Language' => 'en-US,en;q=0.9',
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Origin' => 'https://www.linkedin.com',
                    'Referer' => 'https://www.linkedin.com/login',
                ],
                'form_params' => [
                    'session_key' => $email,
                    'session_password' => $password,
                    'loginCsrfParam' => $csrfToken,
                    'trk' => 'guest_homepage-basic_sign-in-submit',
                ],
                'allow_redirects' => [
                    'max' => 5,
                    'track_redirects' => true,
                ],
            ]);

            $statusCode = $response->getStatusCode();
            
            // Success codes: 200 or redirect to feed (302/303)
            if ($statusCode >= 200 && $statusCode < 400) {
                error_log("Login request completed with status: {$statusCode}");
                return;
            }

            // Check if we got a challenge (2FA, CAPTCHA, etc.)
            $body = (string) $response->getBody();
            if (stripos($body, 'challenge') !== false || 
                stripos($body, 'verification') !== false ||
                stripos($body, 'checkpoint') !== false) {
                throw new \Exception('LinkedIn requires additional verification (2FA/CAPTCHA). Please login manually in browser first.');
            }

            throw new \Exception("Login failed with status code: {$statusCode}");

        } catch (GuzzleException $e) {
            throw new \Exception('Login request failed: ' . $e->getMessage());
        }
    }

    /**
     * Extract cookies from the cookie jar
     */
    private function extractCookies(): void
    {
        /** @var SetCookie $cookie */
        foreach ($this->cookieJar as $cookie) {
            $name = $cookie->getName();
            $value = $cookie->getValue();

            if ($name === 'li_at' && !empty($value)) {
                $this->liAtCookie = $value;
                error_log("Extracted li_at cookie: " . substr($value, 0, 20) . "...");
            }

            if ($name === 'JSESSIONID' && !empty($value)) {
                $this->jsessionId = $value;
                error_log("Extracted JSESSIONID cookie: " . substr($value, 0, 20) . "...");
            }
        }
    }

    /**
     * Get li_at cookie
     */
    public function getLiAtCookie(): ?string
    {
        return $this->liAtCookie;
    }

    /**
     * Get JSESSIONID cookie
     */
    public function getJSessionId(): ?string
    {
        return $this->jsessionId;
    }

    /**
     * Validate if cookies are still valid by making a test request
     */
    public static function validateCookies(string $liAt, string $jsessionId): bool
    {
        $client = new Client([
            'timeout' => 10,
            'http_errors' => false,
        ]);

        $cookieJar = CookieJar::fromArray([
            'li_at' => $liAt,
            'JSESSIONID' => $jsessionId,
        ], 'www.linkedin.com');

        try {
            // Test with a simple API endpoint
            $response = $client->get('https://www.linkedin.com/voyager/api/me', [
                'cookies' => $cookieJar,
                'headers' => [
                    'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    'Accept' => 'application/json',
                    'csrf-token' => $jsessionId,
                ],
            ]);

            // 200 = valid, 401/403 = invalid
            return $response->getStatusCode() === 200;

        } catch (\Exception $e) {
            error_log("Cookie validation failed: " . $e->getMessage());
            return false;
        }
    }
}
