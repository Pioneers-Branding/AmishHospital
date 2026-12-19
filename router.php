<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$docRoot = __DIR__;
$rawUri = $_SERVER['REQUEST_URI'] ?? '/';
$qPos = strpos($rawUri, '?');
$rawPath = $qPos === false ? $rawUri : substr($rawUri, 0, $qPos);
$querySuffix = $qPos === false ? '' : substr($rawUri, $qPos);

$rawRel = ltrim(str_replace('\\', '/', $rawPath), '/');
$decodedRel = ltrim(str_replace('\\', '/', rawurldecode($rawPath)), '/');

if (strpos($decodedRel, '..') !== false) {
    http_response_code(400);
    echo 'Bad Request';
    return true;
}

if (in_array(rtrim($decodedRel, '/'), ['router.php', 'build.php', 'router', 'build'], true)) {
    http_response_code(404);
    echo '404 Not Found';
    return true;
}

// Redirect explicit /index, /index/, /index.php and /*.php to clean URLs
if (in_array($decodedRel, ['index', 'index/', 'index.php'], true)) {
    header('Location: /' . $querySuffix, true, 301);
    return true;
}
if (str_ends_with($decodedRel, '.php') && is_file($docRoot . '/' . $decodedRel)) {
    header('Location: /' . substr($rawRel, 0, -4) . '/' . $querySuffix, true, 301);
    return true;
}

// Root homepage
if ($decodedRel === '') {
    chdir($docRoot);
    require $docRoot . '/index.php';
    return true;
}

// Redirect clean URLs without a trailing slash (e.g. /about-amish-hospital) to /about-amish-hospital/
if (!str_ends_with($decodedRel, '/') && is_file($docRoot . '/' . $decodedRel . '.php')) {
    header('Location: /' . $rawRel . '/' . $querySuffix, true, 301);
    return true;
}

// Route trailing-slash URLs to matching .php file (checked before existing directories like blog/)
if (str_ends_with($decodedRel, '/')) {
    $trimmedDecoded = rtrim($decodedRel, '/');
    $phpCandidate = $docRoot . '/' . $trimmedDecoded . '.php';
    if ($trimmedDecoded !== '' && is_file($phpCandidate)) {
        chdir(dirname($phpCandidate));
        require $phpCandidate;
        return true;
    }
}

// Serve static assets via built-in server (CSS, JS, images, fonts, etc.)
$assetCandidate = $docRoot . '/' . $decodedRel;
if (is_file($assetCandidate) && pathinfo($assetCandidate, PATHINFO_EXTENSION) !== 'php') {
    return false;
}

http_response_code(404);
echo '404 Not Found';
return true;
