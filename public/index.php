<?php

require_once __DIR__ . '/../src/CpanelDnsClient.php';
require_once __DIR__ . '/../src/ZoneImporter.php';

$result = null;
$error  = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $host      = isset($_POST['cpanel_host']) ? trim($_POST['cpanel_host']) : '';
    $username  = isset($_POST['cpanel_username']) ? trim($_POST['cpanel_username']) : '';
    $password  = isset($_POST['cpanel_password']) ? trim($_POST['cpanel_password']) : '';
    $apiToken  = isset($_POST['cpanel_api_token']) ? trim($_POST['cpanel_api_token']) : '';
    $verifySsl = isset($_POST['verify_ssl']) && $_POST['verify_ssl'] === '1';

    if (!isset($_FILES['zone_file']) || $_FILES['zone_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please upload a valid zone file.';
    } elseif ($host === '' || $username === '') {
        $error = 'cPanel host and username are required.';
    } elseif ($password === '' && $apiToken === '') {
        $error = 'You must provide either a cPanel password or an API token.';
    } else {
        $tmpPath = $_FILES['zone_file']['tmp_name'];

        // Move to a dedicated temporary path with a safe name
        $targetPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cpanel-zone-importer-' . uniqid() . '.zone';
        if (!move_uploaded_file($tmpPath, $targetPath)) {
            $error = 'Failed to move uploaded file.';
        } else {
            $cpanelConfig = [
                'host'       => $host,
                'username'   => $username,
                'password'   => $apiToken === '' ? $password : null,
                'api_token'  => $apiToken === '' ? null : $apiToken,
                'verify_ssl' => $verifySsl,
            ];

            $result = ZoneImporter::importZoneIntoCpanel($cpanelConfig, $targetPath);

            // Do not keep uploaded zone files on disk longer than needed
            @unlink($targetPath);
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>cPanel Zone Importer</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        :root {
            --bg: #0f172a;
            --bg-elevated: #111827;
            --border-subtle: #1f2937;
            --accent: #2563eb;
            --accent-soft: #1d4ed8;
            --text-main: #f9fafb;
            --text-muted: #9ca3af;
            --danger: #f97373;
            --success: #22c55e;
            --input-bg: #020617;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background-color: var(--bg);
            color: var(--text-main);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem;
        }

        .shell {
            width: 100%;
            max-width: 960px;
            background-color: var(--bg-elevated);
            border-radius: 18px;
            border: 1px solid var(--border-subtle);
            padding: 2rem 2.5rem;
            box-shadow:
                0 22px 40px rgba(15, 23, 42, 0.75),
                0 0 0 1px rgba(15, 23, 42, 0.9);
        }

        .header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .title-block {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .logo-pill {
            width: 40px;
            height: 40px;
            border-radius: 14px;
            background-color: var(--input-bg);
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid var(--border-subtle);
            font-weight: 700;
            color: var(--accent);
        }

        .title-text h1 {
            margin: 0;
            font-size: 1.35rem;
            letter-spacing: 0.03em;
        }

        .title-text p {
            margin: 0.25rem 0 0;
            color: var(--text-muted);
            font-size: 0.9rem;
        }

        .badge {
            padding: 0.25rem 0.6rem;
            border-radius: 999px;
            border: 1px solid var(--border-subtle);
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--text-muted);
            background-color: var(--input-bg);
        }

        .grid {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(0, 1.4fr);
            gap: 1.75rem;
        }

        @media (max-width: 800px) {
            .shell {
                padding: 1.5rem 1.25rem;
            }

            .grid {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        .card {
            background-color: #020617;
            border-radius: 14px;
            border: 1px solid var(--border-subtle);
            padding: 1.5rem 1.75rem;
        }

        .card h2 {
            margin: 0 0 0.5rem;
            font-size: 1rem;
        }

        .card p {
            margin: 0;
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        .field-group {
            margin-top: 1.15rem;
        }

        .field-row {
            display: flex;
            gap: 0.9rem;
        }

        .field {
            flex: 1;
        }

        label {
            display: block;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-bottom: 0.3rem;
            color: var(--text-muted);
        }

        input[type="text"],
        input[type="password"],
        input[type="file"] {
            width: 100%;
            padding: 0.55rem 0.7rem;
            border-radius: 9px;
            border: 1px solid var(--border-subtle);
            background-color: var(--input-bg);
            color: var(--text-main);
            font-size: 0.9rem;
        }

        input[type="text"]:focus,
        input[type="password"]:focus,
        input[type="file"]:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 1px var(--accent-soft);
        }

        input[type="file"] {
            padding: 0.35rem 0.7rem;
        }

        .hint {
            margin-top: 0.25rem;
            font-size: 0.75rem;
            color: var(--text-muted);
        }

        .checkbox-row {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            margin-top: 0.75rem;
            font-size: 0.8rem;
            color: var(--text-muted);
        }

        .checkbox-row input[type="checkbox"] {
            width: 14px;
            height: 14px;
        }

        .actions {
            margin-top: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .btn-primary {
            padding: 0.6rem 1.3rem;
            border-radius: 999px;
            border: none;
            background-color: var(--accent);
            color: white;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
        }

        .btn-primary:hover {
            background-color: var(--accent-soft);
        }

        .btn-primary:focus {
            outline: 2px solid var(--accent-soft);
            outline-offset: 2px;
        }

        .btn-primary span.icon {
            font-size: 1rem;
        }

        .status-text {
            font-size: 0.8rem;
            color: var(--text-muted);
        }

        .status-text strong {
            color: var(--text-main);
        }

        .alert {
            margin-top: 1rem;
            padding: 0.7rem 0.9rem;
            border-radius: 9px;
            font-size: 0.8rem;
        }

        .alert-error {
            border: 1px solid rgba(248, 113, 113, 0.35);
            background-color: rgba(127, 29, 29, 0.35);
            color: #fecaca;
        }

        .alert-success {
            border: 1px solid rgba(34, 197, 94, 0.35);
            background-color: rgba(22, 163, 74, 0.25);
            color: #bbf7d0;
        }

        .results {
            margin-top: 1rem;
            max-height: 340px;
            overflow: auto;
            border-radius: 9px;
            border: 1px solid var(--border-subtle);
            background-color: #020617;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
            font-size: 0.78rem;
        }

        .results pre {
            margin: 0;
            padding: 0.8rem 0.9rem;
            white-space: pre-wrap;
            word-break: break-word;
            color: var(--text-main);
        }

        .aside-list {
            margin-top: 1.1rem;
            padding-left: 1.1rem;
            font-size: 0.8rem;
            color: var(--text-muted);
        }

        .aside-list li + li {
            margin-top: 0.4rem;
        }
    </style>
</head>
<body>
<div class="shell">
    <div class="header">
        <div class="title-block">
            <div class="logo-pill">Z</div>
            <div class="title-text">
                <h1>cPanel Zone Importer</h1>
                <p>Bring your BIND / Cloudflare zone files back into cPanel with a single upload.</p>
            </div>
        </div>
        <div class="badge">Utility · PHP</div>
    </div>

    <div class="grid">
        <div class="card">
            <h2>Import zone file</h2>
            <p>Provide your cPanel credentials and upload a BIND-style zone file. The tool will replay the records using the cPanel API.</p>

            <form method="post" enctype="multipart/form-data">
                <div class="field-group">
                    <div class="field">
                        <label for="cpanel_host">cPanel host</label>
                        <input
                            type="text"
                            id="cpanel_host"
                            name="cpanel_host"
                            placeholder="https://your-cpanel-hostname:2083"
                            required
                        >
                        <div class="hint">Use the HTTPS URL of the cPanel interface, including port 2083.</div>
                    </div>
                </div>

                <div class="field-group field-row">
                    <div class="field">
                        <label for="cpanel_username">Username</label>
                        <input
                            type="text"
                            id="cpanel_username"
                            name="cpanel_username"
                            autocomplete="username"
                            required
                        >
                    </div>
                    <div class="field">
                        <label for="cpanel_password">Password (optional)</label>
                        <input
                            type="password"
                            id="cpanel_password"
                            name="cpanel_password"
                            autocomplete="current-password"
                        >
                        <div class="hint">Ignored if an API token is provided.</div>
                    </div>
                </div>

                <div class="field-group">
                    <div class="field">
                        <label for="cpanel_api_token">API token (preferred, optional)</label>
                        <input
                            type="password"
                            id="cpanel_api_token"
                            name="cpanel_api_token"
                            autocomplete="off"
                        >
                        <div class="hint">If set, the tool uses token-based authentication instead of password.</div>
                    </div>
                </div>

                <div class="field-group">
                    <div class="field">
                        <label for="zone_file">Zone file</label>
                        <input
                            type="file"
                            id="zone_file"
                            name="zone_file"
                            accept=".zone,.txt,text/plain"
                            required
                        >
                        <div class="hint">Upload a BIND/Cloudflare zone export for a single domain.</div>
                    </div>
                </div>

                <div class="checkbox-row">
                    <input type="checkbox" id="verify_ssl" name="verify_ssl" value="1">
                    <label for="verify_ssl">Verify SSL certificates when connecting to cPanel</label>
                </div>

                <div class="actions">
                    <button type="submit" class="btn-primary">
                        <span class="icon">⇪</span>
                        <span>Import into cPanel</span>
                    </button>
                    <div class="status-text">
                        <strong>Note:</strong> Credentials are used only for this request and are not stored.
                    </div>
                </div>

                <?php if ($error !== null): ?>
                    <div class="alert alert-error">
                        <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php if ($result !== null && $error === null): ?>
                    <?php
                    $okCount = 0;
                    $failCount = 0;
                    foreach ($result['results'] as $row) {
                        if (!empty($row['success'])) {
                            $okCount++;
                        } else {
                            $failCount++;
                        }
                    }
                    ?>
                    <div class="alert <?php echo $failCount === 0 ? 'alert-success' : 'alert-error'; ?>">
                        Imported <?php echo (int) $result['imported']; ?> record(s).
                        Success: <?php echo (int) $okCount; ?> · Failed: <?php echo (int) $failCount; ?>.
                    </div>
                    <div class="results">
                        <pre><?php echo htmlspecialchars(json_encode($result, JSON_PRETTY_PRINT), ENT_QUOTES, 'UTF-8'); ?></pre>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <div class="card">
            <h2>How it works</h2>
            <p>
                Modern cPanel builds removed any "import zone file" button from the UI.
                This utility brings that capability back by replaying records over the API.
            </p>

            <ul class="aside-list">
                <li>Parse a BIND/Cloudflare zone file into individual records.</li>
                <li>Translate the records into cPanel API2 <code>ZoneEdit.add_zone_record</code> calls.</li>
                <li>Work with either password-based or API-token authentication.</li>
                <li>Show a compact JSON summary of the import outcome.</li>
            </ul>

            <p class="hint" style="margin-top: 1rem;">
                For production, you should secure this page (for example with HTTP auth or IP
                allowlists) so that it is not publicly accessible.
            </p>
        </div>
    </div>
</div>
</body>
</html>

