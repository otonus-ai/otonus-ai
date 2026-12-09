<?php
// The party page moved to /tamils-christmas/. Keep old organiser links working.
$q = $_SERVER['QUERY_STRING'] ?? '';
header('Location: /tamils-christmas/api.php' . ($q !== '' ? '?' . $q : ''), true, 301);
