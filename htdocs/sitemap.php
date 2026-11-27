<?php
/**
 * sitemap.php — XML sitemap of the PUBLIC pages, built from BASE_URL.
 *
 * Only reads includes/config.php (no session, no database), so it keeps working
 * even when MySQL is down. Add "Sitemap: https://YOUR-DOMAIN/sitemap.php" to robots.txt.
 */

$__cfg = __DIR__ . '/includes/config.php';
if (!is_file($__cfg)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Sitemap unavailable.');
}
require_once $__cfg;
unset($__cfg);

$base = rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/');

// page => [changefreq, priority]
$pages = [
    'index.php'    => ['weekly', '1.0'],
    'about.php'    => ['monthly', '0.8'],
    'help.php'     => ['monthly', '0.7'],
    'contact.php'  => ['monthly', '0.6'],
    'privacy.php'  => ['yearly', '0.5'],
    'terms.php'    => ['yearly', '0.5'],
    'auth/register.php' => ['yearly', '0.6'],
    'auth/login.php' => ['yearly', '0.4'],
];

header('Content-Type: application/xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$x = static function (string $s): string {
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
};

echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach ($pages as $file => [$freq, $priority]) {
    $path = __DIR__ . '/' . $file;
    if (!is_file($path)) {
        continue; // never list a page that does not exist
    }
    $loc = $base . '/' . ($file === 'index.php' ? '' : $file);
    echo "  <url>\n";
    echo '    <loc>', $x($loc), "</loc>\n";
    echo '    <lastmod>', gmdate('Y-m-d', (int) filemtime($path)), "</lastmod>\n";
    echo '    <changefreq>', $freq, "</changefreq>\n";
    echo '    <priority>', $priority, "</priority>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";
