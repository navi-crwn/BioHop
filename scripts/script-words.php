<?php

use Tests\Support\EnglishText;

// Writes packages/bio/resources/script-words.php: every sentence of a tr('…') in resources/js and of a $tr('…') in the
// templates, so the page can bring them in the member's language. Run it after adding or changing one:
//   php scripts/script-words.php
// Then add the sentence to lang/*.json. Both are checked by tests/Feature/EnglishTextTest.php.

require __DIR__.'/../vendor/autoload.php';

$words = EnglishText::allScriptKeys(dirname(__DIR__));
$out = "<?php\n\n// Written by scripts/script-words.php. Do not edit by hand.\n\nreturn [\n";
foreach ($words as $word) {
    $out .= '    '.var_export($word, true).",\n";
}
file_put_contents(__DIR__.'/../packages/bio/resources/script-words.php', $out."];\n");
echo count($words)." sentences\n";
