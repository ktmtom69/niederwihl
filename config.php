<?php
declare(strict_types=1);
// Speicher liegt absichtlich außerhalb des öffentlich erreichbaren Verzeichnisses.
define('DORF_STORAGE', dirname(__DIR__) . '/storage');
define('DORF_CSV', __DIR__ . '/veranstaltungen.csv');
date_default_timezone_set('Europe/Berlin');
