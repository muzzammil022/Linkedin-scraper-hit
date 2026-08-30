<?php

require_once __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;
use App\LinkedInScraper;

// Load environment variables
$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->load();

$liAt = $_ENV['LINKEDIN_LI_AT'];
$jsessionId = $_ENV['LINKEDIN_JSESSIONID'];

echo "Testing LinkedIn Scraper...\n";
echo "Using cookies from .env file\n\n";

try {
    $scraper = new LinkedInScraper($liAt, $jsessionId);
    
    $profileUrl = $argv[1] ?? 'https://www.linkedin.com/in/muzzammil022/';
    echo "Scraping: {$profileUrl}\n\n";
    
    $data = $scraper->scrape($profileUrl);
    
    echo "\n=== SCRAPING RESULTS ===\n";
    echo "Name: " . ($data['name'] ?? 'N/A') . "\n";
    echo "Headline: " . ($data['headline'] ?? 'N/A') . "\n";
    echo "Location: " . ($data['location'] ?? 'N/A') . "\n";
    echo "Experience: " . count($data['experience'] ?? []) . " entries\n";
    echo "Education: " . count($data['education'] ?? []) . " entries\n";
    echo "Skills: " . count($data['skills'] ?? []) . " entries\n";
    echo "\n=== FULL DATA (JSON) ===\n";
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
