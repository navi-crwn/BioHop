<?php

namespace Tests\Feature;

use Hop\Bio\Support\UploadLimits;
use Tests\TestCase;

class UploadLimitsFileTest extends TestCase
{
    /** PHP refuses a bigger file before the editor's own check can run. */
    public function test_php_takes_every_file_the_editor_allows(): void
    {
        $ini = parse_ini_file(public_path('.user.ini'));
        $largest = max(UploadLimits::KB) * 1024;

        $this->assertGreaterThanOrEqual($largest, ini_parse_quantity($ini['upload_max_filesize']));
        $this->assertGreaterThan(ini_parse_quantity($ini['upload_max_filesize']), ini_parse_quantity($ini['post_max_size']));
    }
}
