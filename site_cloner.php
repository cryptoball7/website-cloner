<?php
set_time_limit(0);
ini_set('memory_limit', '512M');

/*
========================================
 SIMPLE PHP SITE CLONER (ONE FILE)
========================================

USAGE:

STEP 1 (SOURCE SITE):
- Upload this file
- Open in browser
- Choose "Create Backup"
- Download archive OR use streaming

STEP 2 (DESTINATION SITE):
- Upload this file
- Open in browser
- Choose "Restore Backup"
- Upload archive OR provide stream URL

========================================
*/

function html($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function db_dump($host, $user, $pass, $name) {
    $mysqli = new mysqli($host, $user, $pass, $name);
    if ($mysqli->connect_error) {
        die("DB Connection failed: " . $mysqli->connect_error);
    }

    $sql = "";
    $tables = [];

    $res = $mysqli->query("SHOW TABLES");
    while ($row = $res->fetch_row()) {
        $tables[] = $row[0];
    }

    foreach ($tables as $table) {
        $res = $mysqli->query("SHOW CREATE TABLE `$table`");
        $row = $res->fetch_row();
        $sql .= "\n\n" . $row[1] . ";\n\n";

        $res = $mysqli->query("SELECT * FROM `$table`");
        while ($r = $res->fetch_assoc()) {
            $cols = array_map(fn($v) => "'" . $mysqli->real_escape_string($v) . "'", array_values($r));
            $sql .= "INSERT INTO `$table` VALUES (" . implode(",", $cols) . ");\n";
        }
    }

    return $sql;
}

function zip_folder($source, $zip, $baseLength) {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($files as $file) {
        if (in_array($file->getFilename(), ['.', '..'])) continue;

        $path = $file->getRealPath();
        $local = substr($path, $baseLength);

        if ($file->isDir()) {
            $zip->addEmptyDir($local);
        } else {
            $zip->addFile($path, $local);
        }
    }
}

function restore_db($sql, $mysqli) {
    $queries = explode(";\n", $sql);
    foreach ($queries as $q) {
        $q = trim($q);
        if ($q) $mysqli->query($q);
    }
}

$action = $_GET['action'] ?? '';

if ($action === 'create') {

    $db_host = $_POST['db_host'];
    $db_user = $_POST['db_user'];
    $db_pass = $_POST['db_pass'];
    $db_name = $_POST['db_name'];
    $mode = $_POST['mode'];

    $tmp = "backup_" . time() . ".zip";

    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::CREATE);

    // Add files
    zip_folder(__DIR__, $zip, strlen(__DIR__) + 1);

    // Add DB
    $dump = db_dump($db_host, $db_user, $db_pass, $db_name);
    $zip->addFromString("database.sql", $dump);

    $zip->close();

    if ($mode === 'download') {
        header('Content-Type: application/zip');
        header("Content-Disposition: attachment; filename=backup.zip");
        readfile($tmp);
        unlink($tmp);
        exit;
    }

    if ($mode === 'stream') {
        echo "<h3>Streaming mode</h3>";
        echo "Provide this URL to destination:<br>";
        echo "<textarea cols=80 rows=3>" . html((isset($_SERVER['HTTPS'])?'https':'http') . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]&stream=1") . "</textarea>";
        exit;
    }
}

if (isset($_GET['stream'])) {
    $tmp = glob("backup_*.zip");
    if (!$tmp) die("No backup found");

    $file = $tmp[0];
    header('Content-Type: application/octet-stream');
    readfile($file);
    exit;
}

if ($action === 'restore') {

    if (!empty($_FILES['file']['tmp_name'])) {
        $zipFile = $_FILES['file']['tmp_name'];
    } else {
        $url = $_POST['stream_url'];
        $zipFile = "temp.zip";
        file_put_contents($zipFile, file_get_contents($url));
    }

    $zip = new ZipArchive();
    $zip->open($zipFile);
    $zip->extractTo(__DIR__);
    $zip->close();

    // Restore DB
    if (file_exists("database.sql")) {
        $mysqli = new mysqli(
            $_POST['db_host'],
            $_POST['db_user'],
            $_POST['db_pass'],
            $_POST['db_name']
        );

        $sql = file_get_contents("database.sql");
        restore_db($sql, $mysqli);
    }

    echo "<h3>Restore complete</h3>";
    exit;
}
?>

<h2>PHP Site Cloner</h2>

<h3>Create Backup (SOURCE)</h3>
<form method="post" action="?action=create">
DB Host: <input name="db_host"><br>
DB User: <input name="db_user"><br>
DB Pass: <input name="db_pass" type="password"><br>
DB Name: <input name="db_name"><br><br>

Mode:
<select name="mode">
<option value="download">Download ZIP</option>
<option value="stream">Stream (no extra storage)</option>
</select><br><br>

<button>Create Backup</button>
</form>

<hr>

<h3>Restore Backup (DESTINATION)</h3>
<form method="post" action="?action=restore" enctype="multipart/form-data">
Upload ZIP: <input type="file" name="file"><br><br>

OR Stream URL:<br>
<input name="stream_url" style="width:400px"><br><br>

DB Host: <input name="db_host"><br>
DB User: <input name="db_user"><br>
DB Pass: <input name="db_pass" type="password"><br>
DB Name: <input name="db_name"><br><br>

<button>Restore</button>
</form>
