<?php

/*
----------------------------------
 ------  Created: 111126   ------
 ------  Joly0             ------
----------------------------------
*/

function customAppFormFields($existing = [])
{
    ob_start();
    ?>
    <table class="table table-bordered table-hover">
        <tr>
            <td class="w-50">
                Name<br>
                <span class="text-small">Internal identifier: lowercase letters and digits, starting with a letter, like "myapp". Cannot be changed later.</span>
            </td>
            <td><input type="text" class="form-control" id="custom-app-name" placeholder="myapp" value="<?= htmlspecialchars($existing['name']) ?>" <?= $existing ? 'readonly' : '' ?>></td>
        </tr>
        <tr>
            <td>
                Display Label<br>
                <span class="text-small">Shown in the navigation bar</span>
            </td>
            <td><input type="text" class="form-control" id="custom-app-label" placeholder="My App" value="<?= htmlspecialchars($existing['label']) ?>"></td>
        </tr>
        <tr>
            <td>
                API Version<br>
                <span class="text-small">The API version prefix (e.g. v1, v3)</span>
            </td>
            <td><input type="text" class="form-control" id="custom-app-api-version" placeholder="v1" value="<?= htmlspecialchars($existing['api_version'] ?: 'v1') ?>"></td>
        </tr>
        <tr>
            <td>
                OpenAPI URL<br>
                <span class="text-small">http(s) URL to the app's openapi.json, used to discover its endpoints.</span>
            </td>
            <td><input type="text" class="form-control" id="custom-app-openapi-url" placeholder="https://example.com/openapi.json" value="<?= htmlspecialchars($existing['openapi_url']) ?>"></td>
        </tr>
        <tr>
            <td>
                Icon (optional)<br>
                <span class="text-small">PNG, JPEG or WebP image for the nav bar. Max 256KB.</span>
                <?php if ($existing['icon']) { ?>
                    <br><br>Current: <img src="<?= htmlspecialchars($existing['icon']) ?>" style="height: 24px;">
                <?php } ?>
            </td>
            <td>
                <input type="file" class="form-control" id="custom-app-icon" accept="image/png,image/jpeg,image/webp">
            </td>
        </tr>
    </table>
    <?php
    return ob_get_clean();
}

function addAppForm($customApps)
{
    ob_start();
    ?>
    <select class="form-select mb-3" id="add-app-select">
        <option value="">Select an app...</option>
        <optgroup label="Built in">
            <?php foreach (StarrApps::LIST as $starrApp) { ?>
                <option value="<?= htmlspecialchars($starrApp) ?>"><?= htmlspecialchars(ucfirst($starrApp)) ?></option>
            <?php } ?>
        </optgroup>
        <optgroup label="Custom">
            <?php foreach ($customApps as $customApp) { ?>
                <option value="<?= htmlspecialchars(strtolower($customApp['name'])) ?>"><?= htmlspecialchars($customApp['label']) ?></option>
            <?php } ?>
        </optgroup>
        <option value="__new__">+ New custom app...</option>
    </select>
    <div id="add-app-custom-fields" class="d-none">
        <?= customAppFormFields() ?>
    </div>
    <div id="add-app-instance-fields" class="d-none">
        <table class="table table-bordered table-hover">
            <tr>
                <td class="w-50">URL</td>
                <td><input type="text" class="form-control" id="add-app-url" placeholder="http://localhost:1111"></td>
            </tr>
            <tr>
                <td>API key</td>
                <td><input type="text" class="form-control" id="add-app-apikey"></td>
            </tr>
            <tr>
                <td>Username</td>
                <td><input type="text" class="form-control" id="add-app-username" placeholder="optional"></td>
            </tr>
            <tr>
                <td>Password</td>
                <td><input type="password" class="form-control" id="add-app-password" placeholder="optional"></td>
            </tr>
        </table>
    </div>
    <?php
    return ob_get_clean();
}

function isShippedCustomApp($name)
{
    return file_exists(ABSOLUTE_PATH . 'apps/' . $name . '.json');
}

function customAppTemplates($name)
{
    $templates = array_map(fn($file) => basename($file, '.json'), glob(APP_USER_TEMPLATES_PATH . $name . '/*.json') ?: []);

    //-- SAME CHARACTERS THE TEMPLATE FORM ALLOWS, ANYTHING ELSE WOULD NEED QUOTING IN THE PATCH
    return array_values(preg_grep('/^[a-zA-Z0-9 _-]+$/D', $templates));
}

//-- REPO PATH => CONTENT OF EVERY FILE NEEDED TO SHIP THE APP
function customAppFiles($customApp, $templates)
{
    $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    $files = ['root/app/www/public/apps/' . $customApp['name'] . '.json' => json_encode([
        'label'       => $customApp['label'],
        'api_version' => $customApp['api_version'],
        'openapi_url' => $customApp['openapi_url'],
        'icon'        => $customApp['icon'] ?: ''
    ], $flags) . "\n"];

    foreach (array_intersect(customAppTemplates($customApp['name']), $templates) as $template) {
        $endpoints = json_decode(file_get_contents(APP_USER_TEMPLATES_PATH . $customApp['name'] . '/' . $template . '.json'), true);

        if ($endpoints && is_array($endpoints)) {
            $files['root/app/www/public/templates/' . $customApp['name'] . '/' . $template . '.json'] = json_encode($endpoints, $flags) . "\n";
        }
    }

    return $files;
}

//-- ONLY ADDS FILES, SO IT CAN BE WRITTEN BY HAND AND NEVER CONFLICTS WITH ANOTHER SUBMISSION
function customAppPatch($files)
{
    $patch = '';

    foreach ($files as $path => $content) {
        $lines  = explode("\n", rtrim($content, "\n"));
        $patch .= 'diff --git a/' . $path . ' b/' . $path . "\n";
        $patch .= "new file mode 100644\n--- /dev/null\n";
        $patch .= '+++ b/' . $path . (str_contains($path, ' ') ? "\t" : '') . "\n"; //-- GIT ENDS NAMES WITH SPACES WITH A TAB
        $patch .= '@@ -0,0 +1,' . count($lines) . " @@\n";
        $patch .= '+' . implode("\n+", $lines) . "\n";
    }

    return $patch;
}

function customAppSubmission($customApp, $files)
{
    $templates = array_map(fn($path) => basename($path, '.json'), array_slice(array_keys($files), 1));
    $text      = 'PR title: `feat: add ' . $customApp['label'] . "`\n\n";
    $text     .= 'Adds ' . $customApp['label'] . " to the apps that ship with Starr Proxy.\n\n";
    $text     .= '- Name: `' . $customApp['name'] . "`\n";
    $text     .= '- Label: ' . $customApp['label'] . "\n";
    $text     .= '- API version: ' . $customApp['api_version'] . "\n";
    $text     .= '- OpenAPI URL: ' . $customApp['openapi_url'] . "\n";
    $text     .= '- Icon: ' . ($customApp['icon'] ? 'in the attached file' : 'none') . "\n";
    $text     .= '- Templates: ' . ($templates ? implode(', ', $templates) : 'none') . "\n\n";
    $text     .= "For maintainers: `git apply` the attached file on `develop`.";
    $text     .= $templates ? ' Add missing template names to "Current templates" in the README.' : '';

    $contents = '';
    foreach ($files as $path => $content) {
        if ($path == array_key_first($files) && $customApp['icon']) {
            $content = str_replace($customApp['icon'], '(in the attached file)', $content);
        }

        $contents .= "\n\n`" . $path . "`\n\n```json\n" . $content . '```';
    }

    //-- GITHUB REJECTS TEXT OVER 65536 CHARACTERS
    return $text . (strlen($text . $contents) < 60000 ? $contents : "\n\nThe files are too long to list here, see the attached file.") . "\n";
}

//-- REASONS TO NOT GENERATE ANYTHING
function customAppUrlError($url)
{
    $parts = parse_url($url ?: '') ?: [];

    if (!isset($parts['host'])) {
        return 'The app needs an OpenAPI URL before it can be shared';
    }

    return isset($parts['user']) || isset($parts['pass']) ? 'Remove the username and password from the OpenAPI URL first' : '';
}

//-- THINGS IN THE OPENAPI URL THAT SHOULD NOT BE POSTED PUBLICLY OR ONLY WORK AT HOME
function customAppUrlWarnings($url)
{
    $parts = parse_url($url ?: '') ?: [];
    if (!isset($parts['host'])) {
        return [];
    }

    $host     = strtolower(trim($parts['host'], '[]'));
    $isIp     = filter_var($host, FILTER_VALIDATE_IP);
    $warnings = [];

    if ($isIp ? !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) : (!str_contains($host, '.') || preg_match('/\.(local|lan|home|internal|localdomain|arpa)$/', $host))) {
        $warnings[] = 'The OpenAPI URL is a local address, so it will not work for anyone else. Change it to a public one first.';
    }
    if (isset($parts['query'])) {
        $warnings[] = 'The OpenAPI URL contains parameters (after the "?"). Make sure there is no API key in it.';
    }

    return $warnings;
}

function generatePrForm($customApp)
{
    $templates = customAppTemplates($customApp['name']);

    ob_start();
    ?>
    <?php foreach (customAppUrlWarnings($customApp['openapi_url']) as $warning) { ?>
        <div class="alert alert-warning"><?= htmlspecialchars($warning) ?></div>
    <?php } ?>
    <p>Share <?= htmlspecialchars($customApp['label']) ?> so it ships with Starr Proxy for everyone. Your instances, API keys and logins are not included.</p>
    <?php if ($templates) { ?>
        <p class="mb-1">Include your templates (optional):</p>
        <div class="mb-3">
            <?php foreach ($templates as $index => $template) { ?>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="generate-pr-template-<?= $index ?>" value="<?= htmlspecialchars($template) ?>" onchange="updateGeneratePr(<?= intval($customApp['id']) ?>)">
                    <label class="form-check-label" for="generate-pr-template-<?= $index ?>"><?= htmlspecialchars($template) ?></label>
                </div>
            <?php } ?>
        </div>
    <?php } ?>
    <ol>
        <li class="mb-2"><button class="btn btn-sm btn-outline-info generate-pr-action" onclick="clipboard('generate-pr-text', 'val')" disabled><i class="far fa-copy"></i> Copy text</button></li>
        <li class="mb-2"><button class="btn btn-sm btn-outline-info generate-pr-action" onclick="downloadGeneratedPr()" disabled><i class="fas fa-download"></i> Download file</button></li>
        <li class="mb-2">
            <a class="btn btn-sm btn-outline-success" href="<?= htmlspecialchars('https://github.com/Notifiarr/starrproxy/issues/new?' . http_build_query(['template' => 'custom_app.yml', 'title' => 'App - ' . $customApp['label']])) ?>" target="_blank" rel="noopener"><i class="fab fa-github"></i> Open GitHub issue</a>
            <br><span class="text-small">Paste the text, drag the downloaded file into the attachment field and submit.</span>
        </li>
    </ol>
    <textarea class="form-control" id="generate-pr-text" rows="12" aria-label="Text for the GitHub issue" readonly></textarea>
    <?php
    return ob_get_clean();
}
