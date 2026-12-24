<?php
require_once __DIR__ . '/app/page.php';
gh_page_start('المساعد و فحص الصورة', 'assistant.php');
echo file_get_contents(__DIR__ . '/partials/doctor.html');
gh_page_end('assistant.php');
