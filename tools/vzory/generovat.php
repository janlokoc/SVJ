<?php
declare(strict_types=1);
// Vyrobí vzory ve Wordu do assets/vzory/ z textů v app/ext/vzory_word_lib.php: php tools/vzory/generovat.php
require __DIR__ . '/../../app/ext/vzory_word_lib.php';
foreach (vzory_word_files() as $file => [$name, $blocks]) {
    vzor_docx_write(__DIR__ . '/../../assets/vzory/' . $file, $name, $blocks);
    echo $file, "\n";
}
