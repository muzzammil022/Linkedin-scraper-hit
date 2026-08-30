<?php

namespace App;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Exception\GuzzleException;

/**
 * LinkedIn Profile Scraper - Comprehensive Data Extraction
 * 
 * Reverse engineered LinkedIn's API by analyzing browser network requests.
 * Extracts ALL available profile data by mimicking real browser behavior.
 * 
 * @author Reverse Engineered
 */
class LinkedInScraper
{
    private Client $client;
    private ?string $liAtCookie = null;
    private ?string $jsessionId = null;
    private ?string $email = null;
    private ?string $password = null;
    private ?CookieCache $cookieCache = null;
    private ?string $profileUrn = null;
    private ?string $publicIdentifier = null;

    public function __construct(?string $liAtCookie = null, ?string $jsessionId = null)
    {
        if ($liAtCookie && $jsessionId) {
            $this->liAtCookie = $liAtCookie;
            $this->jsessionId = $jsessionId;
        }
        
        $this->client = new Client([
            'timeout' => 30,
            'connect_timeout' => 10,
            'verify' => true,
            'http_errors' => false,
            'allow_redirects' => true,
            'decode_content' => true,
            'curl' => [
                CURLOPT_BUFFERSIZE => 256000,
            ],
        ]);

        $this->cookieCache = new CookieCache();
    }

    public function setCredentials(string $email, string $password): self
    {
        $this->email = $email;
        $this->password = $password;
        return $this;
    }

    private function ensureAuthenticated(): void
    {
        if (!empty($this->liAtCookie) && !empty($this->jsessionId)) {
            error_log("Using provided cookies");
            return;
        }

        $cachedCookies = $this->cookieCache->get();
        if ($cachedCookies) {
            $this->liAtCookie = $cachedCookies['li_at'];
            $this->jsessionId = $cachedCookies['JSESSIONID'];
            error_log("Using cached cookies");
            return;
        }

        if (!$this->email || !$this->password) {
            throw new \Exception('No valid cookies and no credentials provided');
        }

        $auth = new LinkedInAuth();
        $cookies = $auth->authenticate($this->email, $this->password);
        $this->liAtCookie = $cookies['li_at'];
        $this->jsessionId = $cookies['JSESSIONID'];
        $this->cookieCache->set($cookies);
    }

    private function getBrowserHeaders(): array
    {
        return [
            'accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
            'accept-language' => 'en-GB,en;q=0.9',
            'cache-control' => 'no-cache',
            'sec-ch-ua' => '"Chromium";v="122", "Not(A:Brand";v="24"',
            'sec-ch-ua-mobile' => '?0',
            'sec-ch-ua-platform' => '"macOS"',
            'sec-fetch-dest' => 'document',
            'sec-fetch-mode' => 'navigate',
            'sec-fetch-site' => 'none',
            'sec-fetch-user' => '?1',
            'upgrade-insecure-requests' => '1',
            'user-agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
        ];
    }

    private function getVoyagerHeaders(): array
    {
        return [
            'accept' => 'application/vnd.linkedin.normalized+json+2.1',
            'accept-language' => 'en-GB,en;q=0.9',
            'cache-control' => 'no-cache',
            'csrf-token' => $this->jsessionId,
            'sec-ch-ua' => '"Chromium";v="122", "Not(A:Brand";v="24"',
            'sec-ch-ua-mobile' => '?0',
            'sec-ch-ua-platform' => '"macOS"',
            'sec-fetch-dest' => 'empty',
            'sec-fetch-mode' => 'cors',
            'sec-fetch-site' => 'same-origin',
            'user-agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            'x-li-lang' => 'en_US',
            'x-li-page-instance' => 'urn:li:page:d_flagship3_profile_view_base;' . bin2hex(random_bytes(8)),
            'x-restli-protocol-version' => '2.0.0',
        ];
    }

    private function getCookieJar(): CookieJar
    {
        return CookieJar::fromArray([
            'li_at' => $this->liAtCookie,
            'JSESSIONID' => $this->jsessionId,
        ], 'www.linkedin.com');
    }

    /**
     * Main scrape method - extracts ALL available profile data
     */
    public function scrape(string $profileUrl): array
    {
        $this->ensureAuthenticated();

        $vanityName = $this->extractVanityName($profileUrl);
        if (!$vanityName) {
            throw new \Exception('Invalid LinkedIn profile URL');
        }
        
        $this->publicIdentifier = $vanityName;
        error_log("=== SCRAPING PROFILE: {$vanityName} ===");

        // Step 1: Fetch profile page HTML (contains embedded data)
        $profileData = $this->fetchProfilePage($vanityName);
        
        // Step 2: Extract profile URN for API calls
        $this->extractProfileUrn($profileData);
        
        // Step 3: Fetch detailed sections via Voyager API
        $this->fetchAllVoyagerData($profileData, $vanityName);
        
        // Step 4: Normalize and return
        $normalized = $this->normalizeProfileData($profileData, $profileUrl);
        
        error_log("=== SCRAPING COMPLETE: " . count($normalized) . " fields ===");
        return $normalized;
    }

    private function extractVanityName(string $url): ?string
    {
        $pattern = '#(?:https?://)?(?:www\.)?linkedin\.com/in/([^/\?]+)#i';
        if (preg_match($pattern, $url, $matches)) {
            return trim($matches[1]);
        }
        return null;
    }

    private function fetchProfilePage(string $vanityName): array
    {
        $url = "https://www.linkedin.com/in/{$vanityName}/";
        error_log("Fetching profile page with native curl: {$url}");
        error_log("Cookie li_at length: " . strlen($this->liAtCookie));
        error_log("Cookie JSESSIONID: " . $this->jsessionId);
        
        // Initialize curl
        $ch = curl_init();
        
        // Build cookie string
        $cookies = "li_at={$this->liAtCookie}; JSESSIONID={$this->jsessionId}";
        
        // Set curl options matching browser behavior
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_ENCODING => '', // Accept all encodings
            CURLOPT_COOKIE => $cookies,
            CURLOPT_HTTPHEADER => [
                'accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
                'accept-language: en-GB,en;q=0.9',
                'cache-control: no-cache',
                'pragma: no-cache',
                'sec-ch-ua: "Chromium";v="122", "Not(A:Brand";v="24"',
                'sec-ch-ua-mobile: ?0',
                'sec-ch-ua-platform: "macOS"',
                'sec-fetch-dest: document',
                'sec-fetch-mode: navigate',
                'sec-fetch-site: none',
                'sec-fetch-user: ?1',
                'upgrade-insecure-requests: 1',
                'user-agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            ],
        ]);
        
        // Execute request
        $html = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($html === false) {
            error_log("Curl error: {$error}");
            throw new \Exception("Failed to fetch profile page: {$error}");
        }
        
        error_log("Final URL: {$finalUrl}");
        error_log("HTTP Code: {$httpCode}");
        
        // Check if we were redirected to login page
        if (strpos($finalUrl, '/login') !== false || strpos($finalUrl, '/authwall') !== false) {
            error_log("Redirected to login/authwall - cookies may be invalid");
            throw new \Exception("Authentication failed: Cookies expired or invalid. Please update them in .env");
        }
        
        if ($httpCode !== 200) {
            error_log("Response preview: " . substr($html, 0, 500));
            throw new \Exception("Failed to fetch profile: HTTP {$httpCode}");
        }
        
        error_log("Profile page fetched successfully: " . strlen($html) . " bytes");
        
        return $this->parseProfileHTML($html);
    }

    private function parseProfileHTML(string $html): array
    {
        $profile = [];
        
        // Extract title
        if (preg_match('/<title>([^<]+)<\/title>/', $html, $matches)) {
            $title = html_entity_decode($matches[1]);
            $parts = preg_split('/ [|-] /', $title);
            if (count($parts) > 0) {
                $name = trim($parts[0]);
                $profile['name'] = $name;
                $nameParts = explode(' ', $name, 2);
                $profile['firstName'] = $nameParts[0] ?? '';
                $profile['lastName'] = $nameParts[1] ?? '';
            }
        }
        
        // Extract meta description
        if (preg_match('/<meta\s+name="description"\s+content="([^"]+)"/i', $html, $matches)) {
            $profile['metaDescription'] = html_entity_decode($matches[1]);
        }
        
        // Extract Open Graph data
        preg_match_all('/<meta\s+property="og:([^"]+)"\s+content="([^"]+)"/i', $html, $ogMatches, PREG_SET_ORDER);
        foreach ($ogMatches as $match) {
            if ($match[1] === 'title') $profile['ogTitle'] = html_entity_decode($match[2]);
            if ($match[1] === 'description') $profile['headline'] = html_entity_decode($match[2]);
            if ($match[1] === 'image') $profile['profilePicture'] = html_entity_decode($match[2]);
        }
        
        // Extract embedded Voyager data from <code> tags
        preg_match_all('/<code[^>]*><!--({.*?})--><\/code>/s', $html, $codeMatches);
        foreach ($codeMatches[1] as $jsonStr) {
            try {
                $data = json_decode($jsonStr, true);
                if ($data && isset($data['included'])) {
                    $this->extractVoyagerEntities($data, $profile);
                    error_log("Extracted " . count($data['included']) . " Voyager entities from HTML");
                }
            } catch (\Exception $e) {
                continue;
            }
        }
        
        return $profile;
    }

    private function extractVoyagerEntities(array $data, array &$profile): void
    {
        if (!isset($data['included'])) return;
        
        foreach ($data['included'] as $entity) {
            if (!isset($entity['$type'])) continue;
            
            $type = $entity['$type'];
            
            // Profile basic info
            if ($type === 'com.linkedin.voyager.identity.profile.Profile') {
                if (isset($entity['firstName'])) $profile['firstName'] = $entity['firstName'];
                if (isset($entity['lastName'])) $profile['lastName'] = $entity['lastName'];
                if (isset($entity['headline'])) $profile['headline'] = $entity['headline'];
                if (isset($entity['summary'])) $profile['about'] = $entity['summary'];
                if (isset($entity['locationName'])) $profile['location'] = $entity['locationName'];
                if (isset($entity['entityUrn'])) {
                    $profile['entityUrn'] = $entity['entityUrn'];
                    $this->profileUrn = $entity['entityUrn'];
                }
                if (isset($entity['publicIdentifier'])) {
                    $profile['publicIdentifier'] = $entity['publicIdentifier'];
                    $this->publicIdentifier = $entity['publicIdentifier'];
                }
            }
            
            // Experience
            if ($type === 'com.linkedin.voyager.identity.profile.Position') {
                if (!isset($profile['experience'])) $profile['experience'] = [];
                $exp = [
                    'title' => $entity['title'] ?? null,
                    'companyName' => $entity['companyName'] ?? null,
                    'description' => $entity['description'] ?? null,
                    'locationName' => $entity['locationName'] ?? null,
                ];
                if (isset($entity['timePeriod'])) {
                    $exp['startDate'] = $this->formatDate($entity['timePeriod']['startDate'] ?? null);
                    $exp['endDate'] = $this->formatDate($entity['timePeriod']['endDate'] ?? null);
                }
                $profile['experience'][] = $exp;
            }
            
            // Education
            if ($type === 'com.linkedin.voyager.identity.profile.Education') {
                if (!isset($profile['education'])) $profile['education'] = [];
                $edu = [
                    'schoolName' => $entity['schoolName'] ?? null,
                    'degreeName' => $entity['degreeName'] ?? null,
                    'fieldOfStudy' => $entity['fieldOfStudy'] ?? null,
                ];
                if (isset($entity['timePeriod'])) {
                    $edu['startDate'] = $this->formatDate($entity['timePeriod']['startDate'] ?? null);
                    $edu['endDate'] = $this->formatDate($entity['timePeriod']['endDate'] ?? null);
                }
                $profile['education'][] = $edu;
            }
            
            // Skills
            if ($type === 'com.linkedin.voyager.identity.profile.Skill') {
                if (!isset($profile['skills'])) $profile['skills'] = [];
                if (isset($entity['name'])) {
                    $profile['skills'][] = [
                        'name' => $entity['name'],
                        'endorsementCount' => $entity['endorsementCount'] ?? 0,
                    ];
                }
            }
            
            // Certifications
            if ($type === 'com.linkedin.voyager.identity.profile.Certification') {
                if (!isset($profile['certifications'])) $profile['certifications'] = [];
                $profile['certifications'][] = [
                    'name' => $entity['name'] ?? null,
                    'authority' => $entity['authority'] ?? null,
                    'licenseNumber' => $entity['licenseNumber'] ?? null,
                    'timePeriod' => $entity['timePeriod'] ?? null,
                ];
            }
            
            // Projects
            if ($type === 'com.linkedin.voyager.identity.profile.Project') {
                if (!isset($profile['projects'])) $profile['projects'] = [];
                $profile['projects'][] = [
                    'title' => $entity['title'] ?? null,
                    'description' => $entity['description'] ?? null,
                    'url' => $entity['url'] ?? null,
                ];
            }
            
            // Languages
            if ($type === 'com.linkedin.voyager.identity.profile.Language') {
                if (!isset($profile['languages'])) $profile['languages'] = [];
                if (isset($entity['name'])) {
                    $profile['languages'][] = $entity['name'];
                }
            }
            
            // Publications
            if ($type === 'com.linkedin.voyager.identity.profile.Publication') {
                if (!isset($profile['publications'])) $profile['publications'] = [];
                $profile['publications'][] = [
                    'name' => $entity['name'] ?? null,
                    'publisher' => $entity['publisher'] ?? null,
                    'description' => $entity['description'] ?? null,
                    'url' => $entity['url'] ?? null,
                ];
            }
            
            // Honors & Awards
            if ($type === 'com.linkedin.voyager.identity.profile.Honor') {
                if (!isset($profile['honors'])) $profile['honors'] = [];
                $profile['honors'][] = [
                    'title' => $entity['title'] ?? null,
                    'issuer' => $entity['issuer'] ?? null,
                    'description' => $entity['description'] ?? null,
                ];
            }
            
            // Volunteer Experience
            if ($type === 'com.linkedin.voyager.identity.profile.VolunteerExperience') {
                if (!isset($profile['volunteer'])) $profile['volunteer'] = [];
                $profile['volunteer'][] = [
                    'role' => $entity['role'] ?? null,
                    'companyName' => $entity['companyName'] ?? null,
                    'description' => $entity['description'] ?? null,
                ];
            }
        }
    }

    private function extractProfileUrn(array $profileData): void
    {
        if (isset($profileData['entityUrn'])) {
            $this->profileUrn = $profileData['entityUrn'];
            error_log("Profile URN: {$this->profileUrn}");
        }
    }

    /**
     * Fetch additional data from Voyager API endpoints
     */
    private function fetchAllVoyagerData(array &$profileData, string $vanityName): void
    {
        // Try dash/profiles endpoint for comprehensive data
        $dashData = $this->voyagerGet('/voyager/api/identity/dash/profiles', [
            'q' => 'memberIdentity',
            'memberIdentity' => $vanityName,
            'decorationId' => 'com.linkedin.voyager.dash.deco.identity.profile.FullProfileWithEntities-65',
        ]);
        
        if ($dashData) {
            $this->mergeVoyagerData($dashData, $profileData);
            error_log("Fetched dash profiles data");
        }
        
        // Contact info
        $contactInfo = $this->voyagerGet("/voyager/api/identity/profiles/{$vanityName}/profileContactInfo");
        if ($contactInfo) {
            $profileData['contactInfo'] = $this->parseContactInfo($contactInfo);
            error_log("Fetched contact info");
        }
        
        // Network info
        $networkInfo = $this->voyagerGet("/voyager/api/identity/profiles/{$vanityName}/networkinfo");
        if ($networkInfo) {
            $profileData['networkInfo'] = $networkInfo;
            error_log("Fetched network info");
        }
    }

    private function voyagerGet(string $endpoint, array $params = []): ?array
    {
        $url = 'https://www.linkedin.com' . $endpoint;
        if ($params) {
            $url .= '?' . http_build_query($params);
        }
        
        error_log("Voyager API request: {$endpoint}");
        
        // Initialize curl
        $ch = curl_init();
        
        // Build cookie string
        $cookies = "li_at={$this->liAtCookie}; JSESSIONID={$this->jsessionId}";
        
        // Set curl options for Voyager API
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_COOKIE => $cookies,
            CURLOPT_HTTPHEADER => [
                'accept: application/vnd.linkedin.normalized+json+2.1',
                'accept-language: en-GB,en;q=0.9',
                'cache-control: no-cache',
                'csrf-token: ' . $this->jsessionId,
                'pragma: no-cache',
                'sec-ch-ua: "Chromium";v="122", "Not(A:Brand";v="24"',
                'sec-ch-ua-mobile: ?0',
                'sec-ch-ua-platform: "macOS"',
                'sec-fetch-dest: empty',
                'sec-fetch-mode: cors',
                'sec-fetch-site: same-origin',
                'user-agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                'x-li-lang: en_US',
                'x-li-page-instance: urn:li:page:d_flagship3_profile_view_base;' . bin2hex(random_bytes(8)),
                'x-restli-protocol-version: 2.0.0',
            ],
        ]);
        
        // Execute request
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($response === false) {
            error_log("Voyager API curl error: {$error}");
            return null;
        }
        
        if ($httpCode === 200) {
            $data = json_decode($response, true);
            if ($data) {
                error_log("Voyager API {$endpoint}: Success");
                return $data;
            }
        }
        
        error_log("Voyager API {$endpoint}: HTTP {$httpCode}");
        return null;
    }

    private function mergeVoyagerData(array $dashData, array &$profileData): void
    {
        // Save dash data for debugging
        @file_put_contents('/tmp/linkedin_dash_data.json', json_encode($dashData, JSON_PRETTY_PRINT));
        
        // Extract from 'included' array
        if (isset($dashData['included']) && is_array($dashData['included'])) {
            foreach ($dashData['included'] as $entity) {
                if (!isset($entity['$type'])) continue;
                
                $type = $entity['$type'];
                
                // Main profile entity
                if ($type === 'com.linkedin.voyager.dash.identity.profile.Profile' || 
                    strpos($type, 'Profile') !== false) {
                    
                    // Check if this is the target profile
                    if (isset($entity['publicIdentifier']) && 
                        $entity['publicIdentifier'] === $this->publicIdentifier) {
                        
                        error_log("Found main profile entity for {$this->publicIdentifier}");
                        
                        if (isset($entity['firstName'])) $profileData['firstName'] = $entity['firstName'];
                        if (isset($entity['lastName'])) $profileData['lastName'] = $entity['lastName'];
                        if (isset($entity['headline'])) $profileData['headline'] = $entity['headline'];
                        
                        // Summary might be in multiLocaleSummary
                        if (isset($entity['multiLocaleSummary']['en_US'])) {
                            $profileData['about'] = $entity['multiLocaleSummary']['en_US'];
                        } elseif (isset($entity['summary'])) {
                            $profileData['about'] = $entity['summary'];
                        }
                        
                        // Location
                        if (isset($entity['locationName'])) {
                            $profileData['location'] = $entity['locationName'];
                        } elseif (isset($entity['geoLocationName'])) {
                            $profileData['location'] = $entity['geoLocationName'];
                        }
                        
                        // Profile picture
                        if (isset($entity['profilePicture']['displayImageReference']['vectorImage']['rootUrl'])) {
                            $rootUrl = $entity['profilePicture']['displayImageReference']['vectorImage']['rootUrl'];
                            $profileData['profilePicture'] = $rootUrl . 'shrink_800_800/0/0?e=1000000000&v=beta&t=abc';
                        }
                    }
                }
                
                // Position (Experience)
                if (strpos($type, 'Position') !== false) {
                    if (!isset($profileData['experience'])) $profileData['experience'] = [];
                    
                    $exp = [];
                    if (isset($entity['title'])) $exp['title'] = $entity['title'];
                    if (isset($entity['companyName'])) $exp['companyName'] = $entity['companyName'];
                    if (isset($entity['description'])) $exp['description'] = $entity['description'];
                    if (isset($entity['locationName'])) $exp['location'] = $entity['locationName'];
                    
                    if (isset($entity['timePeriod'])) {
                        $exp['startDate'] = $this->formatDate($entity['timePeriod']['startDate'] ?? null);
                        $exp['endDate'] = $this->formatDate($entity['timePeriod']['endDate'] ?? null);
                    }
                    
                    if (!empty($exp)) {
                        $profileData['experience'][] = $exp;
                    }
                }
                
                // Education
                if (strpos($type, 'Education') !== false) {
                    if (!isset($profileData['education'])) $profileData['education'] = [];
                    
                    $edu = [];
                    if (isset($entity['schoolName'])) $edu['schoolName'] = $entity['schoolName'];
                    if (isset($entity['degreeName'])) $edu['degreeName'] = $entity['degreeName'];
                    if (isset($entity['fieldOfStudy'])) $edu['fieldOfStudy'] = $entity['fieldOfStudy'];
                    
                    if (isset($entity['timePeriod'])) {
                        $edu['startDate'] = $this->formatDate($entity['timePeriod']['startDate'] ?? null);
                        $edu['endDate'] = $this->formatDate($entity['timePeriod']['endDate'] ?? null);
                    }
                    
                    if (!empty($edu)) {
                        $profileData['education'][] = $edu;
                    }
                }
                
                // Skills
                if (strpos($type, 'Skill') !== false) {
                    if (!isset($profileData['skills'])) $profileData['skills'] = [];
                    
                    if (isset($entity['name'])) {
                        $profileData['skills'][] = [
                            'name' => $entity['name'],
                            'endorsementCount' => $entity['endorsementCount'] ?? 0,
                        ];
                    }
                }
                
                // Certifications
                if (strpos($type, 'Certification') !== false) {
                    if (!isset($profileData['certifications'])) $profileData['certifications'] = [];
                    
                    $cert = [];
                    if (isset($entity['name'])) $cert['name'] = $entity['name'];
                    if (isset($entity['authority'])) $cert['authority'] = $entity['authority'];
                    
                    if (!empty($cert)) {
                        $profileData['certifications'][] = $cert;
                    }
                }
                
                // Languages
                if (strpos($type, 'Language') !== false) {
                    if (!isset($profileData['languages'])) $profileData['languages'] = [];
                    
                    if (isset($entity['name'])) {
                        $profileData['languages'][] = $entity['name'];
                    }
                }
                
                // Volunteer
                if (strpos($type, 'Volunteer') !== false) {
                    if (!isset($profileData['volunteer'])) $profileData['volunteer'] = [];
                    
                    $vol = [];
                    if (isset($entity['role'])) $vol['role'] = $entity['role'];
                    if (isset($entity['companyName'])) $vol['companyName'] = $entity['companyName'];
                    if (isset($entity['description'])) $vol['description'] = $entity['description'];
                    
                    if (!empty($vol)) {
                        $profileData['volunteer'][] = $vol;
                    }
                }
            }
            
            error_log("Processed " . count($dashData['included']) . " entities from dash API");
        }
    }

    private function parseContactInfo(array $data): array
    {
        $contact = [];
        
        if (isset($data['emailAddress'])) $contact['email'] = $data['emailAddress'];
        if (isset($data['websites'])) $contact['websites'] = $data['websites'];
        if (isset($data['twitterHandles'])) $contact['twitter'] = $data['twitterHandles'];
        if (isset($data['phoneNumbers'])) $contact['phoneNumbers'] = $data['phoneNumbers'];
        if (isset($data['birthDateOn'])) $contact['birthdate'] = $data['birthDateOn'];
        if (isset($data['address'])) $contact['address'] = $data['address'];
        
        return $contact;
    }

    private function normalizeProfileData(array $profileData, string $profileUrl): array
    {
        return [
            'profileUrl' => $profileUrl,
            'publicIdentifier' => $this->publicIdentifier,
            'firstName' => $profileData['firstName'] ?? null,
            'lastName' => $profileData['lastName'] ?? null,
            'name' => $profileData['name'] ?? ($profileData['firstName'] ?? '') . ' ' . ($profileData['lastName'] ?? ''),
            'headline' => $profileData['headline'] ?? null,
            'about' => $profileData['about'] ?? null,
            'location' => $profileData['location'] ?? null,
            'profilePicture' => $profileData['profilePicture'] ?? null,
            'experience' => $profileData['experience'] ?? [],
            'education' => $profileData['education'] ?? [],
            'skills' => $profileData['skills'] ?? [],
            'certifications' => $profileData['certifications'] ?? [],
            'projects' => $profileData['projects'] ?? [],
            'languages' => $profileData['languages'] ?? [],
            'publications' => $profileData['publications'] ?? [],
            'honors' => $profileData['honors'] ?? [],
            'volunteer' => $profileData['volunteer'] ?? [],
            'contactInfo' => $profileData['contactInfo'] ?? null,
            'networkInfo' => $profileData['networkInfo'] ?? null,
            'scrapedAt' => date('Y-m-d H:i:s'),
        ];
    }

    private function formatDate(?array $date): ?string
    {
        if (!$date) return null;
        
        $year = $date['year'] ?? '';
        $month = isset($date['month']) ? str_pad($date['month'], 2, '0', STR_PAD_LEFT) : '';
        $day = isset($date['day']) ? str_pad($date['day'], 2, '0', STR_PAD_LEFT) : '';
        
        if ($year && $month) {
            return $day ? "{$year}-{$month}-{$day}" : "{$year}-{$month}";
        }
        
        return $year ?: null;
    }

    // Legacy method kept for compatibility
    public function getProfileContactInfo(string $vanityName): ?array
    {
        return $this->voyagerGet("/voyager/api/identity/profiles/{$vanityName}/profileContactInfo");
    }

    public function getProfileNetworkInfo(string $vanityName): ?array
    {
        return $this->voyagerGet("/voyager/api/identity/profiles/{$vanityName}/networkinfo");
    }
}
