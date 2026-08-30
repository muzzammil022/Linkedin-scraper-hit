<?php

namespace App;

use PDO;

class Database
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Save or update a profile in the database
     */
    public function saveProfile(string $profileUrl, array $profileData): int
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO profiles (profile_url, linkedin_profile_id, profile_data, updated_at)
            VALUES (:profile_url, :linkedin_profile_id, :profile_data, NOW())
            ON DUPLICATE KEY UPDATE
                linkedin_profile_id = :linkedin_profile_id,
                profile_data = :profile_data,
                updated_at = NOW()
        ');

        $linkedinProfileId = $this->extractProfileId($profileData);
        $profileDataJson = json_encode($profileData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $stmt->execute([
            'profile_url' => $profileUrl,
            'linkedin_profile_id' => $linkedinProfileId,
            'profile_data' => $profileDataJson,
        ]);

        return (int) $this->pdo->lastInsertId() ?: $this->getProfileId($profileUrl);
    }

    /**
     * Get a profile by URL
     */
    public function getProfile(string $profileUrl): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, profile_url, linkedin_profile_id, profile_data, created_at, updated_at
            FROM profiles
            WHERE profile_url = :profile_url
            LIMIT 1
        ');

        $stmt->execute(['profile_url' => $profileUrl]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $row['profile_data'] = json_decode($row['profile_data'], true);
        return $row;
    }

    /**
     * Extract profile ID from profile data
     */
    private function extractProfileId(array $profileData): ?string
    {
        // Try to extract from URL
        if (isset($profileData['url'])) {
            $url = $profileData['url'];
            if (preg_match('#/in/([^/\?]+)#', $url, $matches)) {
                return $matches[1];
            }
        }

        return null;
    }

    /**
     * Get profile database ID by URL
     */
    private function getProfileId(string $profileUrl): int
    {
        $stmt = $this->pdo->prepare('
            SELECT id FROM profiles WHERE profile_url = :profile_url LIMIT 1
        ');

        $stmt->execute(['profile_url' => $profileUrl]);
        return (int) $stmt->fetchColumn();
    }
}
