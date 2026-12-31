<?php
/**
 * Last-resort handler: log the technical details and show staff a plain message
 * (no SQL, file paths or credentials on screen).
 */
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    header_remove('X-Powered-By');
}

set_exception_handler(function (Throwable $e) {
    error_log('Unhandled ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

    $message = 'Something went wrong and nothing was saved. Please check the values you entered and try again.';

    if (!headers_sent()) {
        http_response_code(500);
    }

    $wants_json = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
        || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    if ($wants_json) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode(['success' => false, 'message' => $message]);
        return;
    }

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Request failed</title></head>'
        . '<body style="font-family:sans-serif;max-width:32rem;margin:4rem auto;padding:0 1rem;">'
        . '<h1 style="font-size:1.25rem;">Request failed</h1><p>' . $message . '</p>'
        . '<p><a href="javascript:history.back()">Go back</a></p></body></html>';
});
