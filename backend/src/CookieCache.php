<?php

namespace App;

/**
 * Cookie Cache
 * 
 * Stores and retrieves LinkedIn authentication cookies with expiration.
 * Reduces the need for frequent re-authentication.
 */
class CookieCache
{
    private string $cacheFile;
    private int $ttl; // Time to live in seconds

    /**
     * @param string $cacheFile Path to cache file
     * @param int $ttl Cookie TTL in seconds (default: 24 hours)
     */
    public function __construct(string $cacheFile = '/tmp/linkedin_cookies.json', int $ttl = 86400)
    {
        $this->cacheFile = $cacheFile;
        $this->ttl = $ttl;
    }

    /**
     * Get cached cookies if they exist and are valid
     * 
     * @return array|null ['li_at' => string, 'JSESSIONID' => string] or null if expired/invalid
     */
    public function get(): ?array
    {
        if (!file_exists($this->cacheFile)) {
            return null;
        }

        $content = file_get_contents($this->cacheFile);
        if ($content === false) {
            return null;
        }

        $data = json_decode($content, true);
        if (!$data || !isset($data['cookies']) || !isset($data['timestamp'])) {
            return null;
        }

        // Check if expired
        $age = time() - $data['timestamp'];
        if ($age > $this->ttl) {
            error_log("Cached cookies expired (age: {$age}s, ttl: {$this->ttl}s)");
            $this->clear();
            return null;
        }

        // Validate structure
        if (!isset($data['cookies']['li_at']) || !isset($data['cookies']['JSESSIONID'])) {
            return null;
        }

        error_log("Using cached cookies (age: {$age}s)");
        return $data['cookies'];
    }

    /**
     * Save cookies to cache
     * 
     * @param array $cookies ['li_at' => string, 'JSESSIONID' => string]
     * @return bool Success
     */
    public function set(array $cookies): bool
    {
        $data = [
            'cookies' => $cookies,
            'timestamp' => time(),
        ];

        $json = json_encode($data, JSON_PRETTY_PRINT);
        $result = file_put_contents($this->cacheFile, $json);

        if ($result !== false) {
            // Set permissions to be readable only by current user
            chmod($this->cacheFile, 0600);
            error_log("Cookies cached successfully");
            return true;
        }

        error_log("Failed to cache cookies");
        return false;
    }

    /**
     * Clear the cache
     */
    public function clear(): void
    {
        if (file_exists($this->cacheFile)) {
            unlink($this->cacheFile);
            error_log("Cookie cache cleared");
        }
    }

    /**
     * Check if cache exists and is valid
     */
    public function isValid(): bool
    {
        return $this->get() !== null;
    }
}
