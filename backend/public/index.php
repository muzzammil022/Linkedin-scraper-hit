<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use App\LinkedInScraper;
use App\Database;

// Load environment variables
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

// Set JSON response header
header('Content-Type: application/json');

// Handle CORS for frontend
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Route handling
$requestUri = $_SERVER['REQUEST_URI'];
$requestMethod = $_SERVER['REQUEST_METHOD'];

// Parse the route
$route = parse_url($requestUri, PHP_URL_PATH);

// API endpoint: POST /api/scrape
if ($route === '/api/scrape' && $requestMethod === 'POST') {
    handleScrapeRequest();
    exit;
}

// Default route - health check
http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'LinkedIn Profile Scraper API',
    'endpoints' => [
        'POST /api/scrape' => 'Scrape a LinkedIn profile',
    ],
]);
exit;

/**
 * Handle the scrape request
 */
function handleScrapeRequest(): void
{
    try {
        // Get JSON input
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input || !isset($input['profile_url'])) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Missing profile_url in request body',
            ]);
            return;
        }

        $profileUrl = trim($input['profile_url']);

        // Validate LinkedIn URL
        if (!isValidLinkedInUrl($profileUrl)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Invalid LinkedIn profile URL. Must be in format: https://www.linkedin.com/in/username/',
            ]);
            return;
        }

        // Check for required environment variables
        $hasCredentials = !empty($_ENV['LINKEDIN_EMAIL']) && !empty($_ENV['LINKEDIN_PASSWORD']);
        $hasCookies = !empty($_ENV['LINKEDIN_LI_AT']) && !empty($_ENV['LINKEDIN_JSESSIONID']);

        if (!$hasCredentials && !$hasCookies) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error' => 'Server configuration error: LinkedIn credentials or cookies not set. Please contact administrator.',
            ]);
            return;
        }

        // Initialize database connection
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $_ENV['DB_HOST'],
            $_ENV['DB_PORT'],
            $_ENV['DB_DATABASE']
        );

        $pdo = new \PDO(
            $dsn,
            $_ENV['DB_USERNAME'],
            $_ENV['DB_PASSWORD'],
            [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            ]
        );

        $database = new Database($pdo);

        // Initialize scraper based on auth method
        if ($hasCredentials) {
            // Use credentials for automatic authentication
            $scraper = new LinkedInScraper();
            $scraper->setCredentials(
                $_ENV['LINKEDIN_EMAIL'],
                $_ENV['LINKEDIN_PASSWORD']
            );
        } else {
            // Use manual cookies (legacy)
            $scraper = new LinkedInScraper(
                $_ENV['LINKEDIN_LI_AT'],
                $_ENV['LINKEDIN_JSESSIONID']
            );
        }

        // Scrape the profile
        $profileData = $scraper->scrape($profileUrl);

        // Save to database
        $database->saveProfile($profileUrl, $profileData);

        // Return success response
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'profile' => $profileData,
        ]);

    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Failed to scrape profile: ' . $e->getMessage(),
        ]);
    }
}

/**
 * Validate LinkedIn profile URL
 */
function isValidLinkedInUrl(string $url): bool
{
    $pattern = '#^https?://(www\.)?linkedin\.com/in/[^/\?]+/?(\?.*)?$#i';
    return (bool) preg_match($pattern, $url);
}
