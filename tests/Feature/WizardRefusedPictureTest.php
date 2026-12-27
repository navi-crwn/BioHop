<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| A picture the wizard cannot use (too many pixels) is refused before the page is made, so the member
| can fix the picture and press "Create my page" again with the same address.
*/

function hugeJpeg(): UploadedFile
{
    // A tiny file that says it is 9000 by 9000 pixels: getimagesize() reads only the header.
    $img = imagecreate(1, 1);
    imagecolorallocate($img, 200, 40, 90);
    ob_start();
    imagejpeg($img);
    $jpeg = ob_get_clean();
    $sof = strpos($jpeg, "\xFF\xC0");
    $jpeg = substr_replace($jpeg, pack('n', 9000).pack('n', 9000), $sof + 5, 4);
    $path = tempnam(sys_get_temp_dir(), 'huge').'.jpg';
    file_put_contents($path, $jpeg);

    return new UploadedFile($path, 'huge.jpg', 'image/jpeg', null, true);
}

test('a refused wizard picture leaves no page behind', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->postJson('/bio/wizard', ['slug' => 'hugepic', 'title' => 'Huge', 'avatar' => hugeJpeg()])
        ->assertStatus(422)->assertJsonValidationErrors('avatar');

    expect(BioPage::where('slug', 'hugepic')->exists())->toBeFalse();

    $this->postJson('/bio/wizard', ['slug' => 'hugepic', 'title' => 'Huge', 'avatar' => UploadedFile::fake()->image('ok.png', 300, 300)])
        ->assertOk();
    expect(BioPage::where('slug', 'hugepic')->value('avatar_url'))->toStartWith('avatars/');
});
