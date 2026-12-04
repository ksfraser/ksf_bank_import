<!DOCTYPE html>
<html>
<head>
    <title>Keyword Weight Configuration - Bank Import</title>
    <style>
        body { margin: 0; font-family: Arial, sans-serif; line-height: 1.6; }
        .container { max-width: 800px; margin: 0 auto; padding: 20px; }
        h1 { font-size: 1.5em; margin-bottom: 20px; }
        .card { background: #fff; border: 1px solid #ddd; border-radius: 4px; padding: 20px; margin-bottom: 20px; }
        .card h2 { font-size: 1.2em; margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
        th { font-weight: bold; width: 30%; }
        input[type="text"] { width: 100px; padding: 6px; border: 1px solid #ccc; border-radius: 3px; }
        input[type="submit"] { background: #007bff; color: white; border: none; padding: 10px 20px; border-radius: 3px; cursor: pointer; }
        input[type="submit"]:hover { background: #0056b3; }
        .msg { background: #d4edda; color: #155724; padding: 10px; border-radius: 3px; margin-bottom: 20px; border: 1px solid #c3e6cb; }
        .help { font-size: 0.9em; color: #666; margin-top: 5px; }
        a { color: #007bff; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .nav-link { display: inline-block; margin-bottom: 20px; }
    </style>
</head>
<body>
    <div class="container">
        <?php include __DIR__ . '/_nav.php'; ?>

        <h1>Keyword Weight Configuration</h1>

        <?php if ($message): ?>
            <div class="msg"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <p>Configure how keywords are weighted during partner matching. Higher weights give more influence to keywords from that source field or position.</p>

        <form method="post" action="">
            <div class="card">
                <h2>Field Weights</h2>
                <p class="help">Weight applied to keywords based on which transaction field they were extracted from.</p>
                <table>
                    <tr>
                        <th>Field</th>
                        <th>Weight</th>
                        <th>Description</th>
                    </tr>
                    <?php
                    $fieldLabels = [
                        'merchant' => 'Merchant',
                        'category' => 'Category',
                        'memo' => 'Memo',
                        'account' => 'Account',
                        'title' => 'Title',
                        'default' => 'Default (unknown field)',
                    ];
                    foreach ($fieldLabels as $key => $label):
                        $value = isset($fields[$key]) ? $fields[$key] : 1.0;
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($label) ?></td>
                        <td><input type="text" name="field_weight_<?= $key ?>" value="<?= htmlspecialchars((string) $value) ?>"></td>
                        <td><?= htmlspecialchars($label) ?> field keywords</td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>

            <div class="card">
                <h2>Position Weights</h2>
                <p class="help">Weight applied based on the keyword's position within the field text (0 = first word).</p>
                <table>
                    <tr>
                        <th>Position</th>
                        <th>Weight</th>
                        <th>Description</th>
                    </tr>
                    <?php
                    $positionLabels = [
                        0 => 'First word',
                        1 => 'Second word',
                        'default' => 'Default (3rd+ word)',
                    ];
                    foreach ($positionLabels as $key => $label):
                        $value = isset($positions[$key]) ? $positions[$key] : 1.0;
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($label) ?></td>
                        <td><input type="text" name="position_weight_<?= $key ?>" value="<?= htmlspecialchars((string) $value) ?>"></td>
                        <td>Keywords at position <?= $key === 'default' ? '3rd or later' : ($key + 1) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>

            <input type="submit" value="Save Weights">
        </form>

        <div class="nav-link">
            <a href="admin/dashboard">&larr; Back to Admin Dashboard</a>
        </div>
    </div>
</body>
</html>
