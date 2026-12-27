<?php

namespace Tests\Feature;

use Tests\TestCase;

class UploadLimitsFileTest extends TestCase
{
    /** PHP refuses a bigger file before the editor's own check can run. */
    public function test_php_takes_every_picture_the_editor_allows(): void
    {
        $ini = parse_ini_file(public_path('.user.ini'));
        $controller = (string) file_get_contents(base_path('packages/bio/src/Http/Controllers/BioPageController.php'));
        preg_match_all('/image\|max:(\d+)/', $controller, $found);

        $this->assertNotEmpty($found[1]);
        $largest = max(array_map('intval', $found[1])) * 1024;
        $this->assertGreaterThanOrEqual($largest, ini_parse_quantity($ini['upload_max_filesize']));
        $this->assertGreaterThan(ini_parse_quantity($ini['upload_max_filesize']), ini_parse_quantity($ini['post_max_size']));
    }
}
