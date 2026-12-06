<?php

declare(strict_types=1);

use Tests\Support\HttpHost;

require dirname(__DIR__) . '/Support/HttpHost.php';

$root = sys_get_temp_dir() . '/naf-plugins-' . bin2hex(random_bytes(8));
mkdir($root . '/public', 0777, true);
mkdir($root . '/app');
mkdir($root . '/app/views');
mkdir($root . '/translations');
mkdir($root . '/local/src', 0777, true);
file_put_contents($root . '/local/composer.json', '{"name":"test/local","type":"naf-plugin","version":"1.0.0"}');
$manifest = [
    'name'         => 'test/naf-plugin-contracts',
    'scripts'      => ['post-autoload-dump' => '@php -r "require \'vendor/autoload.php\'; Naf\\Support\\PluginDeclarations::generate();"'],
    'repositories' => [
        ['type' => 'path', 'url' => 'local', 'options' => ['symlink' => true]],
        ['type' => 'path', 'url' => dirname(__DIR__, 2), 'options' => ['symlink' => true, 'versions' => ['naf/framework' => '0.2.12']]]],
    'require' => ['test/local' => '*', 'php' => '>=8.3', 'naf/framework' => '*', 'naf/form' => '^0.2.4', 'naf/session' => '^0.2.3', 'naf/view' => '^0.2.3', 'naf/i18n' => '^0.2'],
];
file_put_contents($root . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/.env', "APP_ENV=test\n");
file_put_contents($root . '/public/index.php', '<?php define("BASE_PATH", dirname(__DIR__)); require BASE_PATH . "/vendor/autoload.php"; \Naf\event()->listen(\Naf\Core\Event::RESPONSE_HEADER, static fn($r) => $r->withHeader("X-Application", "present")); \Naf\app()->run();');
file_put_contents($root . '/app/config.php', '<?php return ["language" => "en", "app" => ["translationPath" => "/translations"]];');
file_put_contents($root . '/translations/en.json', '{}');
file_put_contents($root . '/translations/de.json', '{}');
file_put_contents($root . '/app/views/form.phtml', '<form method="post"><input name="_csrf" value="<?= \Naf\View\s(\Naf\Form\csrf()->token()) ?>"></form>');
file_put_contents($root . '/app/routes.php', <<<'PHP'
<?php
use function Naf\route;
route()->add('GET', '/form', static fn() => \Naf\View\render('form'), 'form');
route()->add('POST', '/form', static fn() => \Naf\json(['saved' => true]), 'form.save');
route()->add('GET', '/locale', static fn() => \Naf\json(['language' => \Naf\I18n\lang()]), 'locale');
PHP);
file_put_contents($root . '/public/layout.php', <<<'PHP'
<?php
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
$app = \Naf\app();
echo json_encode([
    'local' => array_map('basename', $app->getPlugin('test/local')->getViewPaths()),
    'view' => array_map('basename', $app->getPlugin('naf/view')->getConfigPaths()),
    'order' => array_keys($app->getPluginBootPlan()),
    'after' => array_keys($app->getPluginBootPlan()['test/local']['after']),
]);
PHP);
$host = null;

try {
    $host     = new HttpHost($root);
    $composer = static function (string ...$args) use ($root): void {
        $process = proc_open(['composer', ...$args, '--no-interaction'], [0 => ['pipe', 'r'], 1 => ['file', $root . '/composer.log', 'a'], 2 => ['file', $root . '/composer.log', 'a']], $pipes, $root);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start Composer.');
        }
        fclose($pipes[0]);
        HttpHost::expect(proc_close($process) === 0, 'Composer: ' . file_get_contents($root . '/composer.log'));
    };
    $composer('install', '--no-dev', '--prefer-dist', '--no-progress');
    $file     = $root . '/vendor/composer/naf-plugins-v1.php';
    $prepared = require $file;
    HttpHost::expect(isset($prepared['naf/view']) && !isset($prepared['test/local']), 'Prepare distributions and discover linked plugins live');
    HttpHost::expect(!str_contains(file_get_contents($file), $root), 'Declarations must be relocatable');
    $host->start();
    $form = $host->request('GET', '/form');
    HttpHost::expect($form['status'] === 200, 'View and session boot: ' . $form['body']);
    preg_match('/name="_csrf" value="([^"]+)"/', $form['body'], $token);
    HttpHost::expect(isset($token[1]) && $token[1] !== '', 'Rendered CSRF token');
    $cookies = [];
    foreach ($form['headers']['set-cookie'] ?? [] as $cookie) {
        $cookies[] = explode(';', $cookie, 2)[0];
    }
    HttpHost::expect($cookies !== [], 'Session cookie');
    $headers = ['Cookie' => implode('; ', $cookies), 'Content-Type' => 'application/x-www-form-urlencoded'];
    HttpHost::expect($host->request('POST', '/form', $headers)['status'] === 400, 'CSRF rejects a missing token');
    $saved = $host->request('POST', '/form', $headers, http_build_query(['_csrf' => $token[1]]));
    HttpHost::expect($saved['status'] === 200 && json_decode($saved['body'], true) === ['saved' => true], 'CSRF accepts the session token');
    $locale = $host->request('GET', '/locale?lang=de');
    HttpHost::expect($locale['status'] === 200 && json_decode($locale['body'], true) === ['language' => 'de'], 'i18n request hook');
    HttpHost::expect(($locale['headers']['x-application'] ?? []) === ['present'], 'Application response header');
    HttpHost::expect(count(array_filter($locale['headers']['set-cookie'] ?? [], static fn(string $cookie) => str_starts_with($cookie, 'lang='))) === 1, 'i18n cookie survives header composition');
    $layout = static function () use ($host): array {
        $response = $host->request('GET', '/layout.php');
        HttpHost::expect($response['status'] === 200, 'Plugin layout: ' . $response['body']);

        return json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    };
    $initial = $layout();
    file_put_contents($root . '/app/plugins.php', '<?php return ["test/local", "naf/view"];');
    $order = $layout()['order'];
    HttpHost::expect(array_search('test/local', $order, true) < array_search('naf/view', $order, true), 'Host priority remains live');
    unlink($root . '/app/plugins.php');

    mkdir($root . '/local/src/views');
    file_put_contents($root . '/local/composer.json', '{"name":"test/local","type":"naf-plugin","version":"1.0.0","extra":{"naf":{"boot":{"after":["naf/view"]}}}}');
    $changed = $layout();
    HttpHost::expect($changed['local'] === ['views'] && $changed['after'] === ['naf/view'], 'New local views and boot hints are immediately visible');
    rmdir($root . '/local/src/views');
    HttpHost::expect($layout()['local'] === [], 'Removed local views disappear');

    // A direct bind mount looks like an ordinary directory. Override discovery per package.
    $view   = $root . '/vendor/naf/view';
    $config = $view . '/' . $prepared['naf/view']['resources']['config'];
    rename($config, $config . '.saved');
    HttpHost::expect($layout()['view'] === $initial['view'], 'Fixed layouts use the declaration');
    file_put_contents($root . '/.env.local', "APP_ENV=test\nNAF_LIVE_PLUGINS=naf/view\n");
    HttpHost::expect($layout()['view'] === [], 'Explicitly live directories bypass the declaration');
    unlink($root . '/.env.local');
    $composer('dump-autoload', '--no-dev');
    HttpHost::expect($layout()['view'] === [], 'Autoload dump refreshes changed paths');
    rename($config . '.saved', $config);
    $prepared['naf/view']['reference'] = 'older-revision';
    $prepared['naf/view']['resources'] = [];
    file_put_contents($file, '<?php return ' . var_export($prepared, true) . ';');
    HttpHost::expect($layout()['view'] === $initial['view'], 'A stale revision falls back to discovery');
    unlink($file);
    HttpHost::expect($layout()['view'] === $initial['view'] && !file_exists($file), 'Missing declarations work without runtime writes');
    $composer('install', '--no-dev');
    HttpHost::expect(is_file($file), 'A repeat install rebuilds declarations');

    unset($manifest['require']['naf/i18n']);
    file_put_contents($root . '/composer.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $composer('update', 'naf/i18n', '--no-dev', '--no-progress', '--no-audit');
    $remaining = require $file;
    HttpHost::expect(isset($prepared['naf/i18n'], $remaining['naf/view']) && !isset($remaining['naf/i18n']), 'Update removes obsolete declarations');
    echo "Plugin integration passed (Form, Session, View, i18n and application response headers).\n";
} finally {
    $host?->stop();
    HttpHost::remove($root);
}
