<?php
/**
 * Verbose AI - Dynamic Sitemap.xml
 * Lists all public crawlable routes: landing, subjects, textbooks, guides, FAQ.
 */

require_once __DIR__ . '/../src/AuthService.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Config.php';

$baseUrl = Config::get('APP_URL') ?: 'https://verboseai.vercel.app';
$pdo = Database::getConnection();

$books = [];
if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT id, title, slug, created_at FROM books WHERE is_active = true AND visibility = 'public' ORDER BY id ASC");
        $books = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        error_log("Sitemap books query error: " . $e->getMessage());
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

// Static public pages
$staticRoutes = [
    ['loc' => '/', 'changefreq' => 'daily', 'priority' => '1.0'],
    ['loc' => '/subjects', 'changefreq' => 'weekly', 'priority' => '0.9'],
    ['loc' => '/guides', 'changefreq' => 'weekly', 'priority' => '0.8'],
    ['loc' => '/faq', 'changefreq' => 'monthly', 'priority' => '0.7'],
];

foreach ($staticRoutes as $route) {
    echo '  <url>' . "\n";
    echo '    <loc>' . htmlspecialchars($baseUrl . $route['loc'], ENT_QUOTES, 'UTF-8') . '</loc>' . "\n";
    echo '    <changefreq>' . htmlspecialchars($route['changefreq']) . '</changefreq>' . "\n";
    echo '    <priority>' . htmlspecialchars($route['priority']) . '</priority>' . "\n";
    echo '  </url>' . "\n";
}

// Dynamic textbook pages
foreach ($books as $book) {
    $slug = !empty($book['slug']) ? $book['slug'] : 'book-' . intval($book['id']);
    echo '  <url>' . "\n";
    echo '    <loc>' . htmlspecialchars($baseUrl . '/textbooks/' . $slug, ENT_QUOTES, 'UTF-8') . '</loc>' . "\n";
    echo '    <changefreq>weekly</changefreq>' . "\n";
    echo '    <priority>0.8</priority>' . "\n";
    echo '  </url>' . "\n";
}

echo '</urlset>' . "\n";