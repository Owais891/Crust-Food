<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/tests/upload_mime_validation_test.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';

$pngPath = tempnam(sys_get_temp_dir(), 'crust-upload-png-');
$textPath = tempnam(sys_get_temp_dir(), 'crust-upload-text-');
$pdfPath = tempnam(sys_get_temp_dir(), 'crust-upload-pdf-');

try {
    file_put_contents(
        $pngPath,
        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j0XQAAAAASUVORK5CYII=', true)
    );
    file_put_contents($textPath, 'plain text pretending to be an image');
    file_put_contents($pdfPath, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
    $_FILES['malformed'] = [
        'name' => ['fake.jpg'],
        'error' => [UPLOAD_ERR_OK],
        'tmp_name' => ['not-a-file'],
        'size' => [10],
    ];

    $checks = [
        'valid PNG content accepted' => upload_mime_type_matches('png', $pngPath),
        'text renamed as JPEG rejected' => !upload_mime_type_matches('jpg', $textPath),
        'valid PDF content accepted' => upload_mime_type_matches('pdf', $pdfPath),
        'unsupported extension rejected' => !upload_mime_type_matches('php', $textPath),
        'malformed upload metadata rejected' => isset(upload_file('malformed', 'not-created')['error']),
        'missing upload remains optional' => upload_file('missing', 'not-created') === null,
    ];

    $failed = 0;
    foreach ($checks as $label => $passed) {
        if (!$passed) {
            $failed++;
            fwrite(STDERR, "FAIL: {$label}\n");
            continue;
        }
        echo "PASS: {$label}\n";
    }
} finally {
    unset($_FILES['malformed']);
    foreach ([$pngPath, $textPath, $pdfPath] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
}

exit($failed === 0 ? 0 : 1);
