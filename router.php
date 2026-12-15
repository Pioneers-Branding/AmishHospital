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

$internalScripts = ['router', 'build'];
if (in_array($decodedRel, ['router.php', 'build.php'], true) || in_array($decodedRel, $internalScripts, true)) {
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
    header('Location: /' . substr($rawRel, 0, -4) . $querySuffix, true, 301);
    return true;
}

// Root homepage
if ($decodedRel === '') {
    chdir($docRoot);
    require $docRoot . '/index.php';
    return true;
}

// Redirect trailing slash URLs (e.g. /about-amish-hospital/, /blog/) to clean extensionless URLs
if (str_ends_with($decodedRel, '/')) {
    $trimmedDecoded = rtrim($decodedRel, '/');
    if ($trimmedDecoded !== '' && !in_array($trimmedDecoded, $internalScripts, true) && is_file($docRoot . '/' . $trimmedDecoded . '.php')) {
        header('Location: /' . rtrim($rawRel, '/') . $querySuffix, true, 301);
        return true;
    }
}

// Route clean extensionless URLs to matching .php file (checked before existing directories like blog/)
$phpCandidate = $docRoot . '/' . $decodedRel . '.php';
if (is_file($phpCandidate)) {
    chdir(dirname($phpCandidate));
    require $phpCandidate;
    return true;
}

// Serve static assets via built-in server (CSS, JS, images, fonts, etc.)
$assetCandidate = $docRoot . '/' . $decodedRel;
if (is_file($assetCandidate) && pathinfo($assetCandidate, PATHINFO_EXTENSION) !== 'php') {
    return false;
}

http_response_code(404);
echo '404 Not Found';
return true;
