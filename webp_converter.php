<?php
/**
 * ============================================================================
 * PrestaShop WebP Image Converter v1.0.0
 * ============================================================================
 * 
 * A free, open-source utility for converting product images to WebP format
 * with automatic .htaccess configuration for optimal browser delivery.
 * 
 * @package     PrestaShop WebP Converter
 * @version     1.0.0
 * @author      Simon Todd
 * @copyright   2024 Simon Todd
 * @license     MIT License
 * @link        https://github.com/simontodd-design
 * 
 * ============================================================================
 * DISCLAIMER
 * ============================================================================
 * This tool is provided "AS IS" without warranty of any kind, express or
 * implied. The author accepts no responsibility for any data loss, damage,
 * or other issues caused by using this tool. 
 * 
 * ALWAYS BACKUP YOUR FILES BEFORE RUNNING ANY OPERATIONS.
 * 
 * ============================================================================
 * USAGE
 * ============================================================================
 * 1. Upload this file to your PrestaShop root directory
 * 2. Access via browser: https://yoursite.com/webp_converter.php
 * 3. Login with your configured password (change TOOL_PASSWORD below!)
 * 4. Scan, convert, and configure .htaccess
 * 5. DELETE THIS FILE when finished (security best practice)
 * 
 * ============================================================================
 * SUPPORT & CONTACT
 * ============================================================================
 * Website: https://simontodd.dev
 * Email:   hello@simontodd.dev
 * GitHub:  https://github.com/simontodd-design
 * ============================================================================
 */

session_start();
set_time_limit(600);
ini_set('memory_limit', '768M');
ini_set('display_errors', 0);
error_reporting(0);

// Custom error handlers for AJAX requests
function jsonErrorHandler($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return false;
    if (!in_array($errno, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR])) return false;
    if (isset($_POST['action'])) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['error' => 'PHP Error: ' . $errstr, 'recoverable' => true]);
        exit;
    }
    return false;
}

function jsonExceptionHandler($e) {
    if (isset($_POST['action'])) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Exception: ' . $e->getMessage(), 'recoverable' => true]);
        exit;
    }
}

function jsonShutdownHandler() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        if (isset($_POST['action'])) {
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Fatal: ' . $error['message'], 'hint' => 'Try reducing chunk size', 'recoverable' => false]);
            exit;
        }
    }
}

set_error_handler('jsonErrorHandler');
set_exception_handler('jsonExceptionHandler');
register_shutdown_function('jsonShutdownHandler');

// ============================================================================
// CONFIGURATION - CHANGE PASSWORD BEFORE USE!
// ============================================================================
define('TOOL_PASSWORD', 'simontodd');  // <-- CHANGE THIS!
define('SESSION_KEY', 'ps_webp_auth_st');
define('CHUNK_SIZE', 50);
define('WEBP_QUALITY', 82);
define('TOOL_VERSION', '1.0.0');
define('HTACCESS_FILE', __DIR__ . '/.htaccess');
define('HTACCESS_BACKUP', __DIR__ . '/.htaccess.webp_backup');
define('LOG_FILE', __DIR__ . '/webp_converter_log.txt');

// Logo SVG
define('LOGO_SVG', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 595.28 841.89"><defs><linearGradient id="lg1" x1="-225.39" y1="933.09" x2="717.42" y2="-9.72" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#df1b67"/><stop offset=".54" stop-color="#ee3e79"/><stop offset="1" stop-color="#ea507f"/></linearGradient></defs><path fill="url(#lg1)" fill-rule="evenodd" d="M-6.73,319.37c4.77-38.72,33.31-73.18,75.35-98.27,38.66-23.07,84.3-40.79,132.59-50.88,112.54-23.44,247.73-24.86,329.76-45.85,114.13-29.15,124.39-110.08,124.39-110.08C751.43,329.77,105.26,193.16,134.5,364.49c7.78,45.6,77.5,93.64,258.5,98.97h0c-107.55,9.93-276.01,28.36-354.93-41-29.33-25.76-49.88-61.84-44.8-103.08ZM556.74,398.14c-78.91-69.36-247.38-50.93-354.93-41h0c180.99,5.33,250.72,53.37,258.5,98.97,29.24,171.32-616.93,34.71-520.87,350.19,0,0,10.26-80.93,124.39-110.08,82.03-20.99,217.22-22.41,329.76-45.85,48.29-10.09,93.94-27.82,132.59-50.88,42.05-25.09,70.58-59.55,75.35-98.27,5.08-41.24-15.47-77.32-44.8-103.08Z"/></svg>');

$authenticated = isset($_SESSION[SESSION_KEY]) && $_SESSION[SESSION_KEY] === true;
$disclaimerAccepted = isset($_SESSION['disclaimer_accepted']) && $_SESSION['disclaimer_accepted'] === true;

// Utility functions
function formatBytes($bytes, $precision = 2) {
    if ($bytes == 0) return '0 B';
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $pow = floor(log($bytes) / log(1024));
    return round($bytes / pow(1024, $pow), $precision) . ' ' . $units[$pow];
}

function logMessage($message) {
    $timestamp = date('Y-m-d H:i:s');
    @file_put_contents(LOG_FILE, "[{$timestamp}] {$message}\n", FILE_APPEND);
}

function getImagePath() {
    return __DIR__ . '/img/p/';
}

function checkWebPSupport() {
    if (!function_exists('imagecreatefromjpeg')) {
        return ['supported' => false, 'message' => 'GD library not installed'];
    }
    if (!function_exists('imagewebp')) {
        return ['supported' => false, 'message' => 'GD library does not support WebP'];
    }
    $gdInfo = gd_info();
    if (empty($gdInfo['WebP Support'])) {
        return ['supported' => false, 'message' => 'WebP support not enabled in GD'];
    }
    return ['supported' => true, 'message' => 'WebP support available'];
}

function scanImages($dir, &$images, $extensions = ['jpg', 'jpeg', 'png']) {
    if (!is_dir($dir)) return;
    $files = @scandir($dir);
    if (!$files) return;
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') continue;
        $path = $dir . '/' . $file;
        if (is_dir($path)) {
            scanImages($path, $images, $extensions);
        } else {
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (in_array($ext, $extensions)) {
                $images[] = $path;
            }
        }
    }
}

function scanWebPFiles($dir, &$webpFiles) {
    if (!is_dir($dir)) return;
    $files = @scandir($dir);
    if (!$files) return;
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') continue;
        $path = $dir . '/' . $file;
        if (is_dir($path)) {
            scanWebPFiles($path, $webpFiles);
        } else {
            if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'webp') {
                $webpFiles[] = $path;
            }
        }
    }
}

function convertToWebP($sourcePath, $quality = WEBP_QUALITY, $dryRun = false) {
    $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
    $webpPath = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $sourcePath);
    
    // Check file exists and is readable
    if (!file_exists($sourcePath)) {
        return ['status' => 'error', 'message' => 'File not found', 'source' => $sourcePath];
    }
    
    if (!is_readable($sourcePath)) {
        return ['status' => 'error', 'message' => 'File not readable', 'source' => $sourcePath];
    }
    
    // Skip if WebP already exists and is up to date
    if (file_exists($webpPath) && filemtime($webpPath) >= filemtime($sourcePath)) {
        return ['status' => 'skipped', 'message' => 'WebP already exists', 'source' => $sourcePath, 'webp' => $webpPath];
    }
    
    // Validate image before processing
    $imageInfo = @getimagesize($sourcePath);
    if ($imageInfo === false) {
        return ['status' => 'error', 'message' => 'Invalid or corrupted image', 'source' => $sourcePath];
    }
    
    // Check actual image type matches extension
    $mimeType = $imageInfo['mime'] ?? '';
    $validTypes = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];
    
    if (!isset($validTypes[$ext]) || !in_array($mimeType, $validTypes[$ext])) {
        return ['status' => 'error', 'message' => 'Mime type mismatch: ' . $mimeType, 'source' => $sourcePath];
    }
    
    // Check image dimensions - very large images may cause memory issues
    $width = $imageInfo[0] ?? 0;
    $height = $imageInfo[1] ?? 0;
    $pixels = $width * $height;
    
    // Estimate memory needed (roughly 4 bytes per pixel for RGBA, plus overhead)
    $estimatedMemory = $pixels * 4 * 2; // x2 for safety margin
    $memoryLimit = ini_get('memory_limit');
    $memoryLimitBytes = convertToBytes($memoryLimit);
    $currentUsage = memory_get_usage(true);
    $availableMemory = $memoryLimitBytes - $currentUsage;
    
    if ($estimatedMemory > $availableMemory && $memoryLimitBytes > 0) {
        return ['status' => 'error', 'message' => 'Image too large (' . $width . 'x' . $height . ')', 'source' => $sourcePath];
    }
    
    if ($dryRun) {
        $estimatedSize = @filesize($sourcePath) * 0.7;
        return ['status' => 'dry_run', 'message' => 'Would convert', 'source' => $sourcePath, 'webp' => $webpPath, 'estimated_savings' => @filesize($sourcePath) * 0.3];
    }
    
    // Attempt conversion with error suppression
    $image = null;
    $errorMsg = '';
    
    try {
        switch ($ext) {
            case 'jpg':
            case 'jpeg':
                $image = @imagecreatefromjpeg($sourcePath);
                if (!$image) {
                    $errorMsg = 'Failed to decode JPEG';
                }
                break;
            case 'png':
                $image = @imagecreatefrompng($sourcePath);
                if ($image) {
                    imagepalettetotruecolor($image);
                    imagealphablending($image, true);
                    imagesavealpha($image, true);
                } else {
                    $errorMsg = 'Failed to decode PNG';
                }
                break;
        }
    } catch (Throwable $e) {
        $errorMsg = 'Exception: ' . $e->getMessage();
    }
    
    if (!$image) {
        return ['status' => 'error', 'message' => $errorMsg ?: 'Failed to read source', 'source' => $sourcePath];
    }
    
    // Attempt WebP creation
    $success = false;
    try {
        $success = @imagewebp($image, $webpPath, $quality);
    } catch (Throwable $e) {
        $errorMsg = 'WebP encode failed: ' . $e->getMessage();
    }
    
    imagedestroy($image);
    
    if (!$success || !file_exists($webpPath)) {
        // Clean up partial file if it exists
        if (file_exists($webpPath)) {
            @unlink($webpPath);
        }
        return ['status' => 'error', 'message' => $errorMsg ?: 'Failed to create WebP', 'source' => $sourcePath];
    }
    
    // Verify the created WebP is valid
    $webpInfo = @getimagesize($webpPath);
    if ($webpInfo === false) {
        @unlink($webpPath);
        return ['status' => 'error', 'message' => 'Created WebP is invalid', 'source' => $sourcePath];
    }
    
    $originalSize = filesize($sourcePath);
    $webpSize = filesize($webpPath);
    $savings = $originalSize - $webpSize;
    
    // If WebP is larger than original, delete it and skip
    if ($webpSize >= $originalSize) {
        @unlink($webpPath);
        return ['status' => 'skipped', 'message' => 'WebP larger than original', 'source' => $sourcePath];
    }
    
    return [
        'status' => 'converted',
        'message' => 'Converted successfully',
        'source' => $sourcePath,
        'webp' => $webpPath,
        'original_size' => $originalSize,
        'webp_size' => $webpSize,
        'savings' => $savings,
        'savings_percent' => $originalSize > 0 ? round(($savings / $originalSize) * 100, 1) : 0,
    ];
}

function convertToBytes($memoryLimit) {
    if ($memoryLimit === '-1') return PHP_INT_MAX;
    $memoryLimit = trim($memoryLimit);
    $last = strtolower($memoryLimit[strlen($memoryLimit) - 1]);
    $value = intval($memoryLimit);
    switch ($last) {
        case 'g': $value *= 1024;
        case 'm': $value *= 1024;
        case 'k': $value *= 1024;
    }
    return $value;
}

function getWebPHtaccessRules() {
    return <<<'HTACCESS'

# BEGIN WebP Serving Rules - Added by Simon Todd WebP Converter
<IfModule mod_rewrite.c>
    RewriteEngine On
    
    # Check if browser supports WebP
    RewriteCond %{HTTP_ACCEPT} image/webp
    
    # Check if WebP version exists
    RewriteCond %{DOCUMENT_ROOT}/$1.webp -f
    
    # Serve WebP instead of JPG/PNG for product images
    RewriteRule ^(img/p/.+)\.(jpe?g|png)$ $1.webp [T=image/webp,E=REQUEST_image,L]
</IfModule>

<IfModule mod_headers.c>
    # Vary header for caching proxies
    Header append Vary Accept env=REQUEST_image
</IfModule>

# Add WebP MIME type
<IfModule mod_mime.c>
    AddType image/webp .webp
</IfModule>
# END WebP Serving Rules

HTACCESS;
}

function hasWebPRules() {
    if (!file_exists(HTACCESS_FILE)) return false;
    $content = @file_get_contents(HTACCESS_FILE);
    return strpos($content, 'BEGIN WebP Serving Rules') !== false;
}

function addWebPRules() {
    if (hasWebPRules()) {
        return ['status' => 'skipped', 'message' => 'WebP rules already present'];
    }
    if (file_exists(HTACCESS_FILE)) {
        if (!@copy(HTACCESS_FILE, HTACCESS_BACKUP)) {
            return ['status' => 'error', 'message' => 'Failed to create backup'];
        }
    }
    $currentContent = file_exists(HTACCESS_FILE) ? file_get_contents(HTACCESS_FILE) : '';
    $newContent = $currentContent . getWebPHtaccessRules();
    if (@file_put_contents(HTACCESS_FILE, $newContent)) {
        logMessage('Added WebP rules to .htaccess');
        return ['status' => 'success', 'message' => 'WebP rules added successfully', 'backup' => HTACCESS_BACKUP];
    }
    return ['status' => 'error', 'message' => 'Failed to write .htaccess'];
}

function removeWebPRules() {
    if (!hasWebPRules()) {
        return ['status' => 'skipped', 'message' => 'No WebP rules found'];
    }
    $content = file_get_contents(HTACCESS_FILE);
    $pattern = '/\n?# BEGIN WebP Serving Rules.*?# END WebP Serving Rules\n?/s';
    $newContent = preg_replace($pattern, '', $content);
    if (@file_put_contents(HTACCESS_FILE, $newContent)) {
        logMessage('Removed WebP rules from .htaccess');
        return ['status' => 'success', 'message' => 'WebP rules removed'];
    }
    return ['status' => 'error', 'message' => 'Failed to update .htaccess'];
}

function restoreHtaccess() {
    if (!file_exists(HTACCESS_BACKUP)) {
        return ['status' => 'error', 'message' => 'No backup file found'];
    }
    if (@copy(HTACCESS_BACKUP, HTACCESS_FILE)) {
        logMessage('Restored .htaccess from backup');
        return ['status' => 'success', 'message' => '.htaccess restored from backup'];
    }
    return ['status' => 'error', 'message' => 'Failed to restore'];
}

// API Request Handler
if (isset($_POST['action']) || isset($_GET['action'])) {
    ob_start();
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? $_GET['action'];
    
    if ($action === 'login') {
        if (($_POST['password'] ?? '') === TOOL_PASSWORD) {
            $_SESSION[SESSION_KEY] = true;
            $_SESSION['disclaimer_accepted'] = false;
            $_SESSION['conversion_data'] = null;
            echo json_encode(['success' => true]);
        } else {
            sleep(1);
            echo json_encode(['success' => false, 'error' => 'Incorrect password']);
        }
        exit;
    }
    
    if ($action === 'logout') {
        session_destroy();
        echo json_encode(['success' => true]);
        exit;
    }
    
    if ($action === 'acceptDisclaimer') {
        $_SESSION['disclaimer_accepted'] = true;
        echo json_encode(['success' => true]);
        exit;
    }
    
    if (!$authenticated) {
        echo json_encode(['error' => 'Not authenticated', 'code' => 401]);
        exit;
    }
    
    switch ($action) {
        case 'getSystemInfo':
            $webpSupport = checkWebPSupport();
            $imagePath = getImagePath();
            $sourceImages = [];
            $webpImages = [];
            $sourceSize = 0;
            $webpSize = 0;
            
            if (is_dir($imagePath)) {
                scanImages($imagePath, $sourceImages);
                scanWebPFiles($imagePath, $webpImages);
                foreach ($sourceImages as $img) {
                    $sourceSize += @filesize($img);
                }
                foreach ($webpImages as $img) {
                    $webpSize += @filesize($img);
                }
            }
            
            echo json_encode([
                'success' => true,
                'webpSupport' => $webpSupport,
                'imagePathExists' => is_dir($imagePath),
                'htaccessWritable' => is_writable(dirname(HTACCESS_FILE)),
                'htaccessRulesActive' => hasWebPRules(),
                'backupExists' => file_exists(HTACCESS_BACKUP),
                'sourceImages' => count($sourceImages),
                'webpImages' => count($webpImages),
                'sourceSize' => $sourceSize,
                'sourceSizeFormatted' => formatBytes($sourceSize),
                'webpSize' => $webpSize,
                'webpSizeFormatted' => formatBytes($webpSize),
                'disclaimerAccepted' => $_SESSION['disclaimer_accepted'] ?? false,
                'toolVersion' => TOOL_VERSION,
            ]);
            break;
            
        case 'scanImages':
            $imagePath = getImagePath();
            $sourceImages = [];
            $webpImages = [];
            scanImages($imagePath, $sourceImages);
            scanWebPFiles($imagePath, $webpImages);
            
            $needsConversion = [];
            $alreadyConverted = [];
            $sourceSize = 0;
            
            foreach ($sourceImages as $img) {
                $webpPath = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $img);
                $sourceSize += @filesize($img);
                if (file_exists($webpPath)) {
                    $alreadyConverted[] = $img;
                } else {
                    $needsConversion[] = $img;
                }
            }
            
            $_SESSION['conversion_data'] = [
                'needsConversion' => $needsConversion,
                'totalSource' => count($sourceImages),
                'alreadyConverted' => count($alreadyConverted),
            ];
            
            echo json_encode([
                'success' => true,
                'totalSource' => count($sourceImages),
                'needsConversion' => count($needsConversion),
                'alreadyConverted' => count($alreadyConverted),
                'webpFiles' => count($webpImages),
                'sourceSize' => $sourceSize,
                'sourceSizeFormatted' => formatBytes($sourceSize),
                'estimatedSavings' => formatBytes($sourceSize * 0.3),
            ]);
            break;
            
        case 'convertBatch':
            $offset = intval($_POST['offset'] ?? 0);
            $dryRun = isset($_POST['dryRun']) && $_POST['dryRun'] === 'true';
            
            if (!isset($_SESSION['conversion_data']['needsConversion'])) {
                echo json_encode(['error' => 'Run scan first']);
                break;
            }
            
            $needsConversion = $_SESSION['conversion_data']['needsConversion'];
            $total = count($needsConversion);
            $batch = array_slice($needsConversion, $offset, CHUNK_SIZE);
            $converted = 0;
            $skipped = 0;
            $errors = 0;
            $spaceSaved = 0;
            $results = [];
            
            foreach ($batch as $img) {
                $result = convertToWebP($img, WEBP_QUALITY, $dryRun);
                if ($result['status'] === 'converted' || $result['status'] === 'dry_run') {
                    $converted++;
                    $spaceSaved += $result['savings'] ?? $result['estimated_savings'] ?? 0;
                    if (!$dryRun) {
                        logMessage("Converted: " . basename($img) . " - Saved " . formatBytes($result['savings'] ?? 0));
                    }
                } elseif ($result['status'] === 'skipped') {
                    $skipped++;
                } else {
                    $errors++;
                    logMessage("Error: " . basename($img) . " - " . $result['message']);
                }
                $results[] = [
                    'file' => basename($img),
                    'status' => $result['status'],
                    'message' => $result['message'],
                    'savings' => isset($result['savings']) ? formatBytes($result['savings']) : null,
                ];
            }
            
            $processed = min($offset + CHUNK_SIZE, $total);
            $complete = $processed >= $total;
            
            echo json_encode([
                'success' => true,
                'processed' => $processed,
                'total' => $total,
                'progress' => $total > 0 ? round(($processed / $total) * 100, 1) : 100,
                'batchConverted' => $converted,
                'batchSkipped' => $skipped,
                'batchErrors' => $errors,
                'batchSaved' => $spaceSaved,
                'batchSavedFormatted' => formatBytes($spaceSaved),
                'complete' => $complete,
                'dryRun' => $dryRun,
                'results' => $results,
            ]);
            break;
            
        case 'deleteWebPBatch':
            $offset = intval($_POST['offset'] ?? 0);
            $dryRun = isset($_POST['dryRun']) && $_POST['dryRun'] === 'true';
            $imagePath = getImagePath();
            
            if ($offset === 0) {
                $webpFiles = [];
                scanWebPFiles($imagePath, $webpFiles);
                $_SESSION['webp_delete_files'] = $webpFiles;
            }
            
            $webpFiles = $_SESSION['webp_delete_files'] ?? [];
            $total = count($webpFiles);
            
            if ($total === 0) {
                echo json_encode(['success' => true, 'complete' => true, 'deleted' => 0, 'message' => 'No WebP files found']);
                break;
            }
            
            $batch = array_slice($webpFiles, $offset, CHUNK_SIZE);
            $deleted = 0;
            $errors = 0;
            $spaceFreed = 0;
            
            foreach ($batch as $webp) {
                if (!file_exists($webp)) continue;
                $size = @filesize($webp);
                if ($dryRun) {
                    $deleted++;
                    $spaceFreed += $size;
                } else {
                    if (@unlink($webp)) {
                        $deleted++;
                        $spaceFreed += $size;
                        logMessage("Deleted: " . basename($webp));
                    } else {
                        $errors++;
                    }
                }
            }
            
            $processed = min($offset + CHUNK_SIZE, $total);
            $complete = $processed >= $total;
            
            if ($complete && !$dryRun) {
                unset($_SESSION['webp_delete_files']);
            }
            
            echo json_encode([
                'success' => true,
                'processed' => $processed,
                'total' => $total,
                'progress' => $total > 0 ? round(($processed / $total) * 100, 1) : 100,
                'batchDeleted' => $deleted,
                'batchErrors' => $errors,
                'batchFreed' => $spaceFreed,
                'batchFreedFormatted' => formatBytes($spaceFreed),
                'complete' => $complete,
                'dryRun' => $dryRun,
            ]);
            break;
            
        case 'addHtaccessRules':
            echo json_encode(addWebPRules());
            break;
            
        case 'removeHtaccessRules':
            echo json_encode(removeWebPRules());
            break;
            
        case 'restoreHtaccess':
            echo json_encode(restoreHtaccess());
            break;
            
        default:
            echo json_encode(['error' => 'Unknown action: ' . $action]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PrestaShop WebP Converter | Simon Todd</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #e01966;
            --primary-hover: #c01555;
            --primary-light: #fce7ef;
            --dark: #383e46;
            --dark-light: #4a525c;
            --white: #ffffff;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --success: #10b981;
            --success-light: #d1fae5;
            --warning: #f59e0b;
            --warning-light: #fef3c7;
            --danger: #ef4444;
            --danger-light: #fee2e2;
            --info: #3b82f6;
            --info-light: #dbeafe;
            --shadow: 0 1px 3px 0 rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--gray-100);
            color: var(--dark);
            line-height: 1.6;
            min-height: 100vh;
        }
        .login-wrapper {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, var(--dark) 0%, #2d3748 100%);
            padding: 20px;
        }
        .login-box {
            background: var(--white);
            padding: 48px;
            border-radius: 24px;
            box-shadow: var(--shadow-lg);
            width: 100%;
            max-width: 440px;
            text-align: center;
        }
        .login-logo { width: 80px; height: 80px; margin: 0 auto 24px; }
        .login-logo svg { width: 100%; height: 100%; }
        .login-title { font-size: 24px; font-weight: 700; margin-bottom: 4px; }
        .login-subtitle { color: var(--gray-500); margin-bottom: 8px; font-size: 14px; }
        .login-author { margin-bottom: 28px; }
        .login-author a { color: var(--primary); text-decoration: none; font-weight: 500; font-size: 14px; }
        .login-author a:hover { text-decoration: underline; }
        .form-group { margin-bottom: 20px; text-align: left; }
        .form-label { display: block; font-size: 14px; font-weight: 600; margin-bottom: 8px; color: var(--gray-700); }
        .form-input {
            width: 100%;
            padding: 14px 18px;
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.2s;
        }
        .form-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px var(--primary-light);
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 14px 28px;
            border: none;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-hover) 100%);
            color: var(--white);
            box-shadow: 0 4px 14px 0 rgba(224, 25, 102, 0.4);
        }
        .btn-primary:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px 0 rgba(224, 25, 102, 0.5);
        }
        .btn-primary:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }
        .btn-secondary { background: var(--gray-200); color: var(--dark); }
        .btn-secondary:hover { background: var(--gray-300); }
        .btn-success { background: var(--success); color: var(--white); }
        .btn-success:hover { background: #059669; }
        .btn-danger { background: var(--danger); color: var(--white); }
        .btn-danger:hover { background: #dc2626; }
        .btn-warning { background: var(--warning); color: var(--white); }
        .btn-warning:hover { background: #d97706; }
        .btn-sm { padding: 10px 18px; font-size: 14px; border-radius: 10px; }
        .btn-block { width: 100%; }
        .error-msg {
            background: var(--danger-light);
            border: 1px solid #fca5a5;
            color: #b91c1c;
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .security-notice {
            margin-top: 24px;
            padding: 16px;
            background: var(--warning-light);
            border-radius: 12px;
            font-size: 13px;
            color: #92400e;
        }
        .app { display: flex; min-height: 100vh; }
        .sidebar {
            width: 280px;
            background: var(--dark);
            color: var(--white);
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            display: flex;
            flex-direction: column;
            z-index: 100;
        }
        .sidebar-header { padding: 20px; border-bottom: 1px solid var(--dark-light); }
        .sidebar-logo { display: flex; align-items: center; gap: 14px; }
        .sidebar-logo-icon { width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; }
        .sidebar-logo-icon svg { width: 100%; height: 100%; }
        .sidebar-logo-text { font-size: 15px; font-weight: 700; }
        .sidebar-logo-version { font-size: 11px; color: var(--gray-400); }
        .sidebar-nav { flex: 1; padding: 16px 12px; overflow-y: auto; }
        .nav-section { margin-bottom: 24px; }
        .nav-section-title { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: var(--gray-500); padding: 0 12px; margin-bottom: 8px; }
        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            border-radius: 10px;
            color: var(--gray-400);
            cursor: pointer;
            transition: all 0.2s;
            margin-bottom: 4px;
            font-weight: 500;
            font-size: 14px;
        }
        .nav-item:hover { background: var(--dark-light); color: var(--white); }
        .nav-item.active { background: var(--primary); color: var(--white); }
        .nav-item-icon { font-size: 18px; width: 24px; text-align: center; }
        .nav-item-badge { margin-left: auto; background: var(--primary); padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 600; }
        .sidebar-footer { padding: 16px; border-top: 1px solid var(--dark-light); text-align: center; }
        .sidebar-footer-brand { margin-bottom: 12px; padding-bottom: 12px; border-bottom: 1px solid var(--dark-light); }
        .sidebar-footer-brand a { color: var(--gray-400); text-decoration: none; font-size: 12px; }
        .sidebar-footer-brand a:hover { color: var(--primary); }
        .main { flex: 1; margin-left: 280px; }
        .topbar {
            background: var(--white);
            padding: 16px 32px;
            border-bottom: 1px solid var(--gray-200);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 50;
        }
        .topbar-title { font-size: 20px; font-weight: 700; }
        .topbar-subtitle { font-size: 13px; color: var(--gray-500); }
        .content { padding: 32px; }
        .card {
            background: var(--white);
            border-radius: 16px;
            box-shadow: var(--shadow);
            margin-bottom: 24px;
            overflow: hidden;
        }
        .card-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--gray-200);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }
        .card-title { font-size: 16px; font-weight: 600; display: flex; align-items: center; gap: 10px; }
        .card-body { padding: 24px; }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: var(--white);
            border-radius: 16px;
            padding: 24px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: flex-start;
            gap: 16px;
        }
        .stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            flex-shrink: 0;
        }
        .stat-icon.primary { background: var(--primary-light); }
        .stat-icon.success { background: var(--success-light); }
        .stat-icon.warning { background: var(--warning-light); }
        .stat-icon.danger { background: var(--danger-light); }
        .stat-icon.info { background: var(--info-light); }
        .stat-value { font-size: 28px; font-weight: 700; color: var(--dark); line-height: 1.2; }
        .stat-label { font-size: 14px; color: var(--gray-500); margin-top: 4px; }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .badge-success { background: var(--success-light); color: #065f46; }
        .badge-warning { background: var(--warning-light); color: #92400e; }
        .badge-danger { background: var(--danger-light); color: #dc2626; }
        .badge-gray { background: var(--gray-200); color: var(--gray-600); }
        .badge-info { background: var(--info-light); color: #1e40af; }
        .progress-container { margin: 24px 0; }
        .progress-header { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 14px; }
        .progress-title { font-weight: 600; }
        .progress-value { color: var(--gray-500); }
        .progress-bar { background: var(--gray-200); border-radius: 10px; height: 10px; overflow: hidden; }
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary) 0%, var(--primary-hover) 100%);
            border-radius: 10px;
            transition: width 0.3s ease;
        }
        .progress-fill.animated {
            background: linear-gradient(90deg, var(--primary) 0%, var(--primary-hover) 50%, var(--primary) 100%);
            background-size: 200% 100%;
            animation: progress-shine 1.5s linear infinite;
        }
        @keyframes progress-shine {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }
        .log-console {
            background: #1a1a2e;
            border-radius: 12px;
            padding: 20px;
            font-family: 'Monaco', 'Consolas', 'Courier New', monospace;
            font-size: 13px;
            max-height: 350px;
            overflow-y: auto;
        }
        .log-entry { padding: 6px 0; display: flex; gap: 12px; border-bottom: 1px solid rgba(255,255,255,0.05); }
        .log-time { color: #6b7280; min-width: 70px; }
        .log-icon { min-width: 20px; }
        .log-message { color: #e5e7eb; flex: 1; word-break: break-word; }
        .log-entry.success .log-message { color: var(--success); }
        .log-entry.error .log-message { color: var(--danger); }
        .log-entry.warning .log-message { color: var(--warning); }
        .log-entry.info .log-message { color: var(--info); }
        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: flex-start;
            gap: 14px;
        }
        .alert-icon { font-size: 22px; flex-shrink: 0; }
        .alert-content { flex: 1; }
        .alert-title { font-weight: 600; margin-bottom: 4px; }
        .alert-text { font-size: 14px; opacity: 0.9; }
        .alert-info { background: var(--info-light); border: 1px solid #93c5fd; }
        .alert-success { background: var(--success-light); border: 1px solid #6ee7b7; }
        .alert-warning { background: var(--warning-light); border: 1px solid #fcd34d; }
        .alert-danger { background: var(--danger-light); border: 1px solid #fca5a5; }
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.6);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s;
            padding: 20px;
        }
        .modal-overlay.active { opacity: 1; visibility: visible; }
        .modal {
            background: var(--white);
            border-radius: 20px;
            max-width: 600px;
            width: 100%;
            max-height: 90vh;
            overflow: hidden;
            transform: scale(0.9) translateY(20px);
            transition: all 0.3s;
        }
        .modal-overlay.active .modal { transform: scale(1) translateY(0); }
        .modal-header { padding: 24px; border-bottom: 1px solid var(--gray-200); display: flex; justify-content: space-between; align-items: center; }
        .modal-title { font-size: 18px; font-weight: 700; }
        .modal-close {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            border: none;
            background: var(--gray-100);
            cursor: pointer;
            font-size: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .modal-close:hover { background: var(--gray-200); }
        .modal-body { padding: 24px; max-height: 60vh; overflow-y: auto; }
        .modal-footer { padding: 20px 24px; border-top: 1px solid var(--gray-200); display: flex; gap: 12px; justify-content: flex-end; }
        .spinner {
            width: 20px;
            height: 20px;
            border: 2px solid var(--gray-300);
            border-top-color: var(--primary);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        .status-list { margin: 16px 0; }
        .status-item { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--gray-100); }
        .status-item:last-child { border-bottom: none; }
        .status-label { font-weight: 500; }
        .hidden { display: none !important; }
        .text-center { text-align: center; }
        .text-muted { color: var(--gray-500); }
        .text-danger { color: var(--danger); }
        .text-success { color: var(--success); }
        .text-sm { font-size: 13px; }
        .mt-4 { margin-top: 16px; }
        .mb-4 { margin-bottom: 16px; }
        .flex { display: flex; }
        .gap-2 { gap: 8px; }
        .gap-4 { gap: 16px; }
        @media (max-width: 768px) {
            .sidebar { width: 100%; position: relative; }
            .main { margin-left: 0; }
            .content { padding: 20px; }
            .stats-grid { grid-template-columns: 1fr; }
            .login-box { padding: 32px 24px; }
        }
    </style>
</head>
<body>

<?php if (!$authenticated): ?>
<div class="login-wrapper">
    <div class="login-box">
        <div class="login-logo"><?php echo LOGO_SVG; ?></div>
        <h1 class="login-title">WebP Converter</h1>
        <p class="login-subtitle">PrestaShop Image Optimization Tool</p>
        <p class="login-author">by <a href="https://simontodd.dev" target="_blank">Simon Todd</a></p>
        <div id="loginError" class="error-msg hidden"></div>
        <form id="loginForm">
            <div class="form-group">
                <label class="form-label">Password</label>
                <input type="password" id="loginPassword" class="form-input" placeholder="Enter password" autofocus required>
            </div>
            <button type="submit" class="btn btn-primary btn-block" id="loginBtn"><span>Access Tool</span></button>
        </form>
        <div class="security-notice">
            <strong>⚠️ Security Notice:</strong> Delete this file immediately after use.
        </div>
    </div>
</div>
<script>
document.getElementById('loginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('loginBtn');
    const err = document.getElementById('loginError');
    const pwd = document.getElementById('loginPassword').value;
    btn.disabled = true;
    btn.innerHTML = '<div class="spinner"></div>';
    err.classList.add('hidden');
    try {
        const fd = new FormData();
        fd.append('action', 'login');
        fd.append('password', pwd);
        const r = await fetch(window.location.href, { method: 'POST', body: fd });
        const data = await r.json();
        if (data.success) {
            window.location.reload();
        } else {
            err.textContent = data.error || 'Login failed';
            err.classList.remove('hidden');
            btn.disabled = false;
            btn.innerHTML = '<span>Access Tool</span>';
        }
    } catch (error) {
        err.textContent = 'Connection error';
        err.classList.remove('hidden');
        btn.disabled = false;
        btn.innerHTML = '<span>Access Tool</span>';
    }
});
</script>

<?php else: ?>
<div class="app">
    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-logo">
                <div class="sidebar-logo-icon"><?php echo LOGO_SVG; ?></div>
                <div>
                    <div class="sidebar-logo-text">WebP Converter</div>
                    <div class="sidebar-logo-version">v<?php echo TOOL_VERSION; ?></div>
                </div>
            </div>
        </div>
        <nav class="sidebar-nav">
            <div class="nav-section">
                <div class="nav-section-title">Overview</div>
                <div class="nav-item active" data-page="dashboard"><span class="nav-item-icon">📊</span><span>Dashboard</span></div>
            </div>
            <div class="nav-section">
                <div class="nav-section-title">Conversion</div>
                <div class="nav-item" data-page="convert"><span class="nav-item-icon">🔄</span><span>Convert Images</span></div>
                <div class="nav-item" data-page="htaccess"><span class="nav-item-icon">⚙️</span><span>.htaccess Config</span></div>
            </div>
            <div class="nav-section">
                <div class="nav-section-title">Revert</div>
                <div class="nav-item" data-page="cleanup"><span class="nav-item-icon">🗑️</span><span>Remove WebP</span><span class="nav-item-badge" id="navWebpCount">0</span></div>
            </div>
        </nav>
        <div class="sidebar-footer">
            <div class="sidebar-footer-brand">
                <a href="https://simontodd.dev" target="_blank">simontodd.dev</a> · <a href="mailto:hello@simontodd.dev">hello@simontodd.dev</a>
            </div>
            <button class="btn btn-secondary btn-sm btn-block" onclick="logout()">Logout</button>
        </div>
    </aside>
    <main class="main">
        <div class="topbar">
            <div>
                <div class="topbar-title" id="pageTitle">Dashboard</div>
                <div class="topbar-subtitle" id="pageSubtitle">Overview of your WebP conversion status</div>
            </div>
        </div>
        <div class="content">
            <div id="page-dashboard" class="page-content">
                <div class="stats-grid" id="mainStats">
                    <div class="stat-card"><div class="stat-icon primary">🖼️</div><div class="stat-content"><div class="stat-value" id="statSourceImages">-</div><div class="stat-label">Source Images</div></div></div>
                    <div class="stat-card"><div class="stat-icon success">✨</div><div class="stat-content"><div class="stat-value" id="statWebpImages">-</div><div class="stat-label">WebP Files</div></div></div>
                    <div class="stat-card"><div class="stat-icon warning">💾</div><div class="stat-content"><div class="stat-value" id="statSourceSize">-</div><div class="stat-label">Original Size</div></div></div>
                    <div class="stat-card"><div class="stat-icon info">📦</div><div class="stat-content"><div class="stat-value" id="statWebpSize">-</div><div class="stat-label">WebP Size</div></div></div>
                </div>
                <div class="card">
                    <div class="card-header"><h3 class="card-title">🔍 System Status</h3><button class="btn btn-secondary btn-sm" onclick="loadDashboard()">↻ Refresh</button></div>
                    <div class="card-body"><div class="status-list" id="systemStatus"><div class="text-muted">Loading...</div></div></div>
                </div>
                <div class="card">
                    <div class="card-header"><h3 class="card-title">ℹ️ How It Works</h3></div>
                    <div class="card-body">
                        <p class="mb-4">This tool converts your product images to WebP format and configures your server to automatically serve the optimized versions.</p>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                            <div style="background: var(--gray-50); padding: 16px; border-radius: 12px;"><strong style="color: var(--primary);">1. Scan & Convert</strong><p class="text-sm text-muted mt-2">Convert JPG/PNG images to WebP while keeping originals.</p></div>
                            <div style="background: var(--gray-50); padding: 16px; border-radius: 12px;"><strong style="color: var(--primary);">2. Configure .htaccess</strong><p class="text-sm text-muted mt-2">Add rules to serve WebP to supporting browsers.</p></div>
                            <div style="background: var(--gray-50); padding: 16px; border-radius: 12px;"><strong style="color: var(--primary);">3. Enjoy Speed</strong><p class="text-sm text-muted mt-2">Visitors get ~30% smaller images automatically.</p></div>
                        </div>
                    </div>
                </div>
            </div>
            <div id="page-convert" class="page-content hidden">
                <div class="alert alert-info"><span class="alert-icon">ℹ️</span><div class="alert-content"><div class="alert-title">Safe Conversion</div><div class="alert-text">Original images are preserved. WebP files are created alongside them.</div></div></div>
                <div class="card">
                    <div class="card-header"><h3 class="card-title">🔄 Convert to WebP</h3></div>
                    <div class="card-body">
                        <div id="convertControls">
                            <p class="mb-4">Scan your product images and convert them to WebP format.</p>
                            <div class="flex gap-2 mb-4"><button class="btn btn-secondary" onclick="scanImages()" id="scanBtn">🔍 Scan Images</button></div>
                            <div id="scanResults" class="hidden">
                                <div class="stats-grid mb-4">
                                    <div class="stat-card"><div class="stat-icon primary">📊</div><div><div class="stat-value" id="scanTotal">0</div><div class="stat-label">Total Images</div></div></div>
                                    <div class="stat-card"><div class="stat-icon warning">⏳</div><div><div class="stat-value" id="scanPending">0</div><div class="stat-label">Need Conversion</div></div></div>
                                    <div class="stat-card"><div class="stat-icon success">✓</div><div><div class="stat-value" id="scanDone">0</div><div class="stat-label">Already Converted</div></div></div>
                                    <div class="stat-card"><div class="stat-icon info">💾</div><div><div class="stat-value" id="scanSavings">~0 MB</div><div class="stat-label">Est. Savings</div></div></div>
                                </div>
                                <div class="flex gap-2">
                                    <button class="btn btn-secondary" onclick="startConversion(true)" id="dryRunBtn">🔍 Dry Run</button>
                                    <button class="btn btn-primary" onclick="startConversion(false)" id="convertBtn">✨ Convert Now</button>
                                </div>
                            </div>
                        </div>
                        <div id="convertProgress" class="hidden">
                            <div class="progress-container">
                                <div class="progress-header"><span class="progress-title" id="convertStage">Converting...</span><span class="progress-value" id="convertPercent">0%</span></div>
                                <div class="progress-bar"><div class="progress-fill animated" id="convertProgressBar" style="width: 0%"></div></div>
                            </div>
                        </div>
                        <div id="convertLog" class="hidden mt-4"><div class="log-console" id="convertLogContent"></div></div>
                        <div id="convertComplete" class="hidden mt-4">
                            <div class="alert alert-success"><span class="alert-icon">✅</span><div class="alert-content"><div class="alert-title" id="convertCompleteTitle">Complete!</div><div class="alert-text" id="convertCompleteText"></div></div></div>
                            <div class="flex gap-2">
                                <button class="btn btn-secondary" onclick="navigateTo('htaccess')">Configure .htaccess</button>
                                <button class="btn btn-secondary" onclick="resetConvert()">Convert More</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div id="page-htaccess" class="page-content hidden">
                <div class="alert alert-info"><span class="alert-icon">ℹ️</span><div class="alert-content"><div class="alert-title">Automatic WebP Serving</div><div class="alert-text">These rules serve WebP to supporting browsers with JPG/PNG fallback.</div></div></div>
                <div class="card">
                    <div class="card-header"><h3 class="card-title">⚙️ .htaccess Configuration</h3><span class="badge" id="htaccessBadge">Checking...</span></div>
                    <div class="card-body">
                        <div class="status-list mb-4">
                            <div class="status-item"><span class="status-label">WebP Rules Status</span><span id="htaccessStatus">Checking...</span></div>
                            <div class="status-item"><span class="status-label">Backup Available</span><span id="backupStatus">Checking...</span></div>
                        </div>
                        <div class="flex gap-2 mb-4">
                            <button class="btn btn-success" onclick="addHtaccessRules()" id="addRulesBtn">✅ Add WebP Rules</button>
                            <button class="btn btn-secondary" onclick="removeHtaccessRules()" id="removeRulesBtn">❌ Remove Rules</button>
                            <button class="btn btn-warning" onclick="restoreHtaccess()" id="restoreBtn" disabled>🔙 Restore Backup</button>
                        </div>
                        <div id="htaccessResult"></div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h3 class="card-title">📋 Rules Preview</h3></div>
                    <div class="card-body"><pre style="background: var(--gray-50); padding: 16px; border-radius: 8px; overflow-x: auto; font-size: 12px;"><?php echo htmlspecialchars(getWebPHtaccessRules()); ?></pre></div>
                </div>
            </div>
            <div id="page-cleanup" class="page-content hidden">
                <div class="alert alert-danger"><span class="alert-icon">⚠️</span><div class="alert-content"><div class="alert-title">Revert Changes</div><div class="alert-text">Delete ALL WebP files and remove .htaccess rules. Original images remain intact.</div></div></div>
                <div class="card">
                    <div class="card-header"><h3 class="card-title">🗑️ Remove WebP Files</h3><span class="badge badge-warning" id="webpCountBadge">0 files</span></div>
                    <div class="card-body">
                        <p class="mb-4">Delete all generated WebP files from your product images folder.</p>
                        <div class="flex gap-2 mb-4">
                            <button class="btn btn-secondary" onclick="startCleanup(true)" id="cleanupDryRunBtn">🔍 Dry Run</button>
                            <button class="btn btn-danger" onclick="confirmCleanup()" id="cleanupBtn">🗑️ Delete All WebP</button>
                        </div>
                        <div id="cleanupProgress" class="hidden">
                            <div class="progress-container">
                                <div class="progress-header"><span class="progress-title" id="cleanupStage">Deleting...</span><span class="progress-value" id="cleanupPercent">0%</span></div>
                                <div class="progress-bar"><div class="progress-fill animated" id="cleanupProgressBar" style="width: 0%"></div></div>
                            </div>
                        </div>
                        <div id="cleanupLog" class="hidden mt-4"><div class="log-console" id="cleanupLogContent"></div></div>
                        <div id="cleanupResult" class="mt-4"></div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h3 class="card-title">🔙 Restore .htaccess</h3></div>
                    <div class="card-body">
                        <p class="mb-4">Restore .htaccess from backup if available.</p>
                        <button class="btn btn-warning" onclick="restoreHtaccess()" id="restoreBtn2" disabled>Restore Backup</button>
                        <div id="restoreResult" class="mt-4"></div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<div class="modal-overlay" id="disclaimerModal">
    <div class="modal" style="max-width: 650px;">
        <div class="modal-header"><h3 class="modal-title">⚠️ Important: Read Before Use</h3></div>
        <div class="modal-body">
            <div style="background: var(--gray-50); border: 1px solid var(--gray-200); border-radius: 12px; padding: 20px; max-height: 300px; overflow-y: auto; font-size: 13px; line-height: 1.7; margin-bottom: 20px;">
                <h4 style="margin: 0 0 8px; color: var(--danger);">⚠️ DISCLAIMER</h4>
                <p>This tool is provided "AS IS" without warranty of any kind.</p>
                <h4 style="margin: 16px 0 8px; color: var(--danger);">⚠️ BEFORE YOU BEGIN</h4>
                <ul style="margin-left: 20px;">
                    <li><strong>BACKUP YOUR FILES:</strong> Create a backup of your /img folder</li>
                    <li><strong>BACKUP .HTACCESS:</strong> Save a copy of your .htaccess file</li>
                    <li><strong>TEST FIRST:</strong> Use Dry Run mode before actual conversion</li>
                </ul>
                <h4 style="margin: 16px 0 8px; color: var(--danger);">⚠️ SECURITY</h4>
                <ul style="margin-left: 20px;">
                    <li><strong>DELETE THIS FILE</strong> immediately after use</li>
                </ul>
            </div>
            <div style="display: flex; align-items: flex-start; gap: 12px; margin-bottom: 20px;">
                <input type="checkbox" id="acceptDisclaimer" style="width: 20px; height: 20px; margin-top: 2px; accent-color: var(--primary);">
                <label for="acceptDisclaimer" style="font-size: 14px; cursor: pointer;">I understand the risks and have backed up my files.</label>
            </div>
        </div>
        <div class="modal-footer"><button class="btn btn-primary" id="acceptDisclaimerBtn" disabled onclick="acceptDisclaimer()">I Understand, Continue</button></div>
    </div>
</div>

<div class="modal-overlay" id="confirmModal">
    <div class="modal">
        <div class="modal-header"><h3 class="modal-title" id="modalTitle">Confirm</h3><button class="modal-close" onclick="closeModal()">&times;</button></div>
        <div class="modal-body" id="modalBody"></div>
        <div class="modal-footer"><button class="btn btn-secondary" onclick="closeModal()">Cancel</button><button class="btn btn-danger" id="modalConfirm">Confirm</button></div>
    </div>
</div>

<script>
const state = { currentPage: 'dashboard', disclaimerAccepted: false, scanData: null };

async function api(action, data = {}) {
    const fd = new FormData();
    fd.append('action', action);
    for (const [k, v] of Object.entries(data)) fd.append(k, v);
    try {
        const response = await fetch(window.location.href, { method: 'POST', body: fd });
        const text = await response.text();
        try { return JSON.parse(text); } catch (e) { return { error: 'Server error', recoverable: true }; }
    } catch (e) { return { error: 'Network error: ' + e.message, recoverable: true }; }
}

const pageTitles = {
    dashboard: ['Dashboard', 'Overview of your WebP conversion status'],
    convert: ['Convert Images', 'Convert JPG/PNG to WebP format'],
    htaccess: ['.htaccess Config', 'Configure automatic WebP serving'],
    cleanup: ['Remove WebP', 'Revert changes and delete WebP files'],
};

function navigateTo(page) {
    if (!state.disclaimerAccepted) return;
    state.currentPage = page;
    document.querySelectorAll('.nav-item').forEach(item => item.classList.toggle('active', item.dataset.page === page));
    document.querySelectorAll('.page-content').forEach(p => p.classList.add('hidden'));
    document.getElementById(`page-${page}`).classList.remove('hidden');
    const [title, subtitle] = pageTitles[page] || [page, ''];
    document.getElementById('pageTitle').textContent = title;
    document.getElementById('pageSubtitle').textContent = subtitle;
    if (page === 'htaccess') updateHtaccessStatus();
    if (page === 'cleanup') updateCleanupStatus();
}

document.querySelectorAll('.nav-item').forEach(item => item.addEventListener('click', () => navigateTo(item.dataset.page)));

async function loadDashboard() {
    const info = await api('getSystemInfo');
    if (info.success) {
        document.getElementById('statSourceImages').textContent = info.sourceImages.toLocaleString();
        document.getElementById('statWebpImages').textContent = info.webpImages.toLocaleString();
        document.getElementById('statSourceSize').textContent = info.sourceSizeFormatted;
        document.getElementById('statWebpSize').textContent = info.webpSizeFormatted;
        document.getElementById('navWebpCount').textContent = info.webpImages;
        let statusHtml = '';
        statusHtml += `<div class="status-item"><span class="status-label">WebP Support (GD)</span><span class="badge ${info.webpSupport.supported ? 'badge-success' : 'badge-danger'}">${info.webpSupport.supported ? '✓ Supported' : '✗ ' + info.webpSupport.message}</span></div>`;
        statusHtml += `<div class="status-item"><span class="status-label">Product Images Folder</span><span class="badge ${info.imagePathExists ? 'badge-success' : 'badge-danger'}">${info.imagePathExists ? '✓ Found' : '✗ Not Found'}</span></div>`;
        statusHtml += `<div class="status-item"><span class="status-label">.htaccess Writable</span><span class="badge ${info.htaccessWritable ? 'badge-success' : 'badge-warning'}">${info.htaccessWritable ? '✓ Yes' : '✗ No'}</span></div>`;
        statusHtml += `<div class="status-item"><span class="status-label">WebP Rules Active</span><span class="badge ${info.htaccessRulesActive ? 'badge-success' : 'badge-gray'}">${info.htaccessRulesActive ? '✓ Active' : '○ Not configured'}</span></div>`;
        statusHtml += `<div class="status-item"><span class="status-label">Conversion Progress</span><span class="badge badge-info">${info.webpImages} / ${info.sourceImages} (${info.sourceImages > 0 ? Math.round(info.webpImages / info.sourceImages * 100) : 0}%)</span></div>`;
        document.getElementById('systemStatus').innerHTML = statusHtml;
    }
}

let convertLogEntries = [];
function addConvertLog(message, type = 'info') {
    const time = new Date().toLocaleTimeString();
    const icons = { success: '✓', error: '✗', warning: '⚠', info: '→' };
    convertLogEntries.push({ time, message, type, icon: icons[type] || '•' });
    const logHtml = convertLogEntries.slice(-100).map(entry => `<div class="log-entry ${entry.type}"><span class="log-time">${entry.time}</span><span class="log-icon">${entry.icon}</span><span class="log-message">${entry.message}</span></div>`).join('');
    const logEl = document.getElementById('convertLogContent');
    logEl.innerHTML = logHtml;
    logEl.scrollTop = logEl.scrollHeight;
}

async function scanImages() {
    const btn = document.getElementById('scanBtn');
    btn.disabled = true;
    btn.innerHTML = '<div class="spinner"></div> Scanning...';
    const result = await api('scanImages');
    if (result.success) {
        state.scanData = result;
        document.getElementById('scanTotal').textContent = result.totalSource.toLocaleString();
        document.getElementById('scanPending').textContent = result.needsConversion.toLocaleString();
        document.getElementById('scanDone').textContent = result.alreadyConverted.toLocaleString();
        document.getElementById('scanSavings').textContent = result.estimatedSavings;
        document.getElementById('scanResults').classList.remove('hidden');
        document.getElementById('convertBtn').disabled = result.needsConversion === 0;
        document.getElementById('dryRunBtn').disabled = result.needsConversion === 0;
    }
    btn.disabled = false;
    btn.innerHTML = '🔍 Scan Images';
}

async function startConversion(dryRun) {
    document.getElementById('convertControls').classList.add('hidden');
    document.getElementById('convertProgress').classList.remove('hidden');
    document.getElementById('convertLog').classList.remove('hidden');
    document.getElementById('convertComplete').classList.add('hidden');
    convertLogEntries = [];
    addConvertLog(dryRun ? 'Starting dry run...' : 'Starting conversion...', 'info');
    let offset = 0, totalConverted = 0, totalSaved = 0, totalErrors = 0, complete = false;
    while (!complete) {
        const result = await api('convertBatch', { offset, dryRun: dryRun.toString() });
        if (result.error) { addConvertLog('Error: ' + result.error, 'error'); break; }
        offset = result.processed;
        totalConverted += result.batchConverted;
        totalSaved += result.batchSaved;
        totalErrors += result.batchErrors;
        complete = result.complete;
        document.getElementById('convertProgressBar').style.width = result.progress + '%';
        document.getElementById('convertPercent').textContent = result.progress + '%';
        document.getElementById('convertStage').textContent = dryRun ? `Previewing... ${result.processed}/${result.total}` : `Converting... ${result.processed}/${result.total}`;
        for (const r of result.results || []) {
            if (r.status === 'converted' || r.status === 'dry_run') addConvertLog(`${r.file} - ${r.savings || 'would convert'}`, 'success');
            else if (r.status === 'error') addConvertLog(`${r.file} - ${r.message}`, 'error');
        }
    }
    document.getElementById('convertProgress').classList.add('hidden');
    document.getElementById('convertComplete').classList.remove('hidden');
    document.getElementById('convertCompleteTitle').textContent = dryRun ? 'Dry Run Complete!' : 'Conversion Complete!';
    document.getElementById('convertCompleteText').textContent = dryRun ? `Would convert ${totalConverted} images, saving ~${formatBytes(totalSaved)}` : `Converted ${totalConverted} images, saved ${formatBytes(totalSaved)}`;
    if (!dryRun) await loadDashboard();
}

function resetConvert() {
    document.getElementById('convertControls').classList.remove('hidden');
    document.getElementById('scanResults').classList.add('hidden');
    document.getElementById('convertProgress').classList.add('hidden');
    document.getElementById('convertLog').classList.add('hidden');
    document.getElementById('convertComplete').classList.add('hidden');
}

async function updateHtaccessStatus() {
    const info = await api('getSystemInfo');
    if (info.htaccessRulesActive) {
        document.getElementById('htaccessBadge').className = 'badge badge-success';
        document.getElementById('htaccessBadge').textContent = '✓ Active';
        document.getElementById('htaccessStatus').innerHTML = '<span class="badge badge-success">✓ Active</span>';
        document.getElementById('addRulesBtn').disabled = true;
        document.getElementById('removeRulesBtn').disabled = false;
    } else {
        document.getElementById('htaccessBadge').className = 'badge badge-gray';
        document.getElementById('htaccessBadge').textContent = '○ Not configured';
        document.getElementById('htaccessStatus').innerHTML = '<span class="badge badge-gray">○ Not configured</span>';
        document.getElementById('addRulesBtn').disabled = false;
        document.getElementById('removeRulesBtn').disabled = true;
    }
    if (info.backupExists) {
        document.getElementById('backupStatus').innerHTML = '<span class="badge badge-success">✓ Available</span>';
        document.getElementById('restoreBtn').disabled = false;
        document.getElementById('restoreBtn2').disabled = false;
    } else {
        document.getElementById('backupStatus').innerHTML = '<span class="badge badge-gray">○ No backup</span>';
        document.getElementById('restoreBtn').disabled = true;
        document.getElementById('restoreBtn2').disabled = true;
    }
}

async function addHtaccessRules() {
    const btn = document.getElementById('addRulesBtn');
    btn.disabled = true;
    btn.innerHTML = '<div class="spinner"></div>';
    const result = await api('addHtaccessRules');
    document.getElementById('htaccessResult').innerHTML = result.status === 'success' ? `<div class="alert alert-success"><span class="alert-icon">✅</span><div class="alert-content"><div class="alert-title">Success!</div><div class="alert-text">${result.message}</div></div></div>` : `<div class="alert alert-${result.status === 'skipped' ? 'warning' : 'danger'}"><span class="alert-icon">${result.status === 'skipped' ? '⚠️' : '❌'}</span><div class="alert-content"><div class="alert-text">${result.message}</div></div></div>`;
    btn.innerHTML = '✅ Add WebP Rules';
    await updateHtaccessStatus();
}

async function removeHtaccessRules() {
    const btn = document.getElementById('removeRulesBtn');
    btn.disabled = true;
    btn.innerHTML = '<div class="spinner"></div>';
    const result = await api('removeHtaccessRules');
    document.getElementById('htaccessResult').innerHTML = result.status === 'success' ? `<div class="alert alert-success"><span class="alert-icon">✅</span><div class="alert-content"><div class="alert-text">${result.message}</div></div></div>` : `<div class="alert alert-danger"><span class="alert-icon">❌</span><div class="alert-content"><div class="alert-text">${result.message}</div></div></div>`;
    btn.innerHTML = '❌ Remove Rules';
    await updateHtaccessStatus();
}

async function restoreHtaccess() {
    const result = await api('restoreHtaccess');
    const alertHtml = result.status === 'success' ? `<div class="alert alert-success"><span class="alert-icon">✅</span><div class="alert-content"><div class="alert-text">${result.message}</div></div></div>` : `<div class="alert alert-danger"><span class="alert-icon">❌</span><div class="alert-content"><div class="alert-text">${result.message}</div></div></div>`;
    document.getElementById('htaccessResult').innerHTML = alertHtml;
    document.getElementById('restoreResult').innerHTML = alertHtml;
    await updateHtaccessStatus();
}

let cleanupLogEntries = [];
function addCleanupLog(message, type = 'info') {
    const time = new Date().toLocaleTimeString();
    const icons = { success: '✓', error: '✗', warning: '⚠', info: '→' };
    cleanupLogEntries.push({ time, message, type, icon: icons[type] || '•' });
    const logHtml = cleanupLogEntries.slice(-100).map(entry => `<div class="log-entry ${entry.type}"><span class="log-time">${entry.time}</span><span class="log-icon">${entry.icon}</span><span class="log-message">${entry.message}</span></div>`).join('');
    const logEl = document.getElementById('cleanupLogContent');
    logEl.innerHTML = logHtml;
    logEl.scrollTop = logEl.scrollHeight;
}

async function updateCleanupStatus() {
    const info = await api('getSystemInfo');
    document.getElementById('webpCountBadge').textContent = `${info.webpImages} files (${info.webpSizeFormatted})`;
    if (info.backupExists) document.getElementById('restoreBtn2').disabled = false;
}

function confirmCleanup() {
    document.getElementById('modalTitle').textContent = 'Delete All WebP Files?';
    document.getElementById('modalBody').innerHTML = `<p>This will <strong>permanently delete</strong> all WebP files.</p><p class="text-muted mt-4">Original JPG/PNG images will not be affected.</p><p class="text-danger mt-4"><strong>⚠️ This cannot be undone!</strong></p>`;
    document.getElementById('modalConfirm').onclick = () => { closeModal(); startCleanup(false); };
    document.getElementById('confirmModal').classList.add('active');
}

async function startCleanup(dryRun) {
    document.getElementById('cleanupProgress').classList.remove('hidden');
    document.getElementById('cleanupLog').classList.remove('hidden');
    document.getElementById('cleanupResult').innerHTML = '';
    cleanupLogEntries = [];
    addCleanupLog(dryRun ? 'Starting dry run...' : 'Starting cleanup...', 'info');
    let offset = 0, totalDeleted = 0, totalFreed = 0, complete = false;
    while (!complete) {
        const result = await api('deleteWebPBatch', { offset, dryRun: dryRun.toString() });
        if (result.error) { addCleanupLog('Error: ' + result.error, 'error'); break; }
        if (dryRun) offset = result.processed;
        totalDeleted += result.batchDeleted;
        totalFreed += result.batchFreed;
        complete = result.complete;
        document.getElementById('cleanupProgressBar').style.width = result.progress + '%';
        document.getElementById('cleanupPercent').textContent = result.progress + '%';
        document.getElementById('cleanupStage').textContent = dryRun ? `Previewing... ${result.processed}/${result.total}` : `Deleting... ${result.processed}/${result.total}`;
        addCleanupLog(`Batch: ${result.batchDeleted} files (${result.batchFreedFormatted})`, result.batchDeleted > 0 ? 'success' : 'info');
    }
    document.getElementById('cleanupProgress').classList.add('hidden');
    document.getElementById('cleanupResult').innerHTML = dryRun ? `<div class="alert alert-info"><span class="alert-icon">ℹ️</span><div class="alert-content"><div class="alert-title">Dry Run Complete</div><div class="alert-text">Would delete ${totalDeleted} files, freeing ${formatBytes(totalFreed)}</div></div></div>` : `<div class="alert alert-success"><span class="alert-icon">✅</span><div class="alert-content"><div class="alert-title">Cleanup Complete!</div><div class="alert-text">Deleted ${totalDeleted} files, freed ${formatBytes(totalFreed)}</div></div></div>`;
    if (!dryRun) { await loadDashboard(); await updateCleanupStatus(); }
}

function formatBytes(bytes) {
    if (bytes === 0) return '0 B';
    const k = 1024, sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
}

function closeModal() { document.getElementById('confirmModal').classList.remove('active'); }
async function logout() { await api('logout'); window.location.reload(); }

async function init() {
    const info = await api('getSystemInfo');
    state.disclaimerAccepted = info.disclaimerAccepted || false;
    if (!state.disclaimerAccepted) document.getElementById('disclaimerModal').classList.add('active');
    loadDashboard();
}

document.getElementById('acceptDisclaimer').addEventListener('change', function() {
    document.getElementById('acceptDisclaimerBtn').disabled = !this.checked;
});

async function acceptDisclaimer() {
    await api('acceptDisclaimer');
    state.disclaimerAccepted = true;
    document.getElementById('disclaimerModal').classList.remove('active');
}

init();
</script>
<?php endif; ?>
</body>
</html>
