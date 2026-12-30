<?php

/*
----------------------------------
 ------  Created: 123026   ------
 ------  Joly0             ------
----------------------------------
*/

//-- Builds a patch for a custom app, applies it with git in an empty repo and compares the files

error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

$tmp = sys_get_temp_dir() . '/starrproxy-patch-' . getmypid();
define('APP_USER_TEMPLATES_PATH', $tmp . '/templates/');
define('ABSOLUTE_PATH', __DIR__ . '/../root/app/www/public/');
require ABSOLUTE_PATH . 'functions/customapps.php';

function check($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

mkdir($tmp . '/templates/myapp', 0755, true);
mkdir($tmp . '/repo');
file_put_contents($tmp . '/templates/myapp/my client.json', '{"/api/v1/system/status":["get"]}');
file_put_contents($tmp . '/templates/myapp/unticked.json', '{"/api/v1/secret-path":["get"]}');
file_put_contents($tmp . '/templates/myapp/bad"name.json', '{"/api/v1/x":["get"]}');

$app = [
    'id' => 1, 'name' => 'myapp', 'label' => "My \"Äpp\"", 'api_version' => 'v1',
    'openapi_url' => 'https://example.com/openapi.json', 'icon' => 'data:image/png;base64,' . str_repeat('QUJD', 80000),
    'apikey' => 'SECRET-APIKEY'
];

$files = customAppFiles($app, ['my client', 'bad"name', '../myapp/unticked']);
$patch = customAppPatch($files);
$text  = customAppSubmission($app, $files);

check(array_keys($files) == ['root/app/www/public/apps/myapp.json', 'root/app/www/public/templates/myapp/my client.json'], 'unexpected files: ' . implode(', ', array_keys($files)));
check(!preg_match('/SECRET|secret-path/', $patch . $text), 'unselected or private data in the output');
check(!str_contains($text, 'base64') && strlen($text) < 60000, 'icon ended up in the text');

file_put_contents($tmp . '/app.patch.txt', $patch);
exec('cd ' . escapeshellarg($tmp . '/repo') . ' && git init -q . && git apply --check ../app.patch.txt 2>&1 && git apply --whitespace=error-all ../app.patch.txt 2>&1', $output, $code);
check($code === 0, 'git apply: ' . implode("\n", $output));

foreach ($files as $path => $content) {
    check(file_get_contents($tmp . '/repo/' . $path) === $content, 'content differs: ' . $path);
}
check(json_decode($files['root/app/www/public/apps/myapp.json'], true)['label'] === $app['label'], 'label changed');

foreach (['http://192.168.1.5/o.json', 'http://localhost/o.json', 'http://[::1]/o.json', 'http://nas.lan/o.json', 'https://example.com/o?apikey=1'] as $url) {
    check(count(customAppUrlWarnings($url)) == 1, 'expected one warning for ' . $url);
}
check(!customAppUrlWarnings($app['openapi_url']) && !customAppUrlError($app['openapi_url']), 'complaint about a public URL');
check(customAppUrlError('') && customAppUrlError('https://u:p@example.com/o'), 'missing URL or login in the URL accepted');

exec('rm -r ' . escapeshellarg($tmp));
echo "custom app patch: ok\n";
