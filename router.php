<?php
// Router für den lokalen PHP-Entwicklungsserver. Dateien außerhalb /public sind nicht erreichbar.
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH) ?: '/';
$file=__DIR__.$path;
if($path!=='/' && is_file($file)) return false;
if($path==='/') { require __DIR__.'/index.html'; return true; }
http_response_code(404); echo 'Nicht gefunden';
