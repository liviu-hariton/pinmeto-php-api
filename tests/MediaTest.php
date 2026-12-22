<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

class MediaTest extends MockServerTestCase {
    // A PNG and a JPEG, both with one pixel
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
    private const JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/wAALCAABAAEBAREA/9k=';

    private function file(string $name, string $content): string
    {
        file_put_contents(self::$directory.'/cache/'.$name, $content);

        return self::$directory.'/cache/'.$name;
    }

    public function testUploads(): void
    {
        $api = $this->client();
        $png = $this->file('image.png', base64_decode(self::PNG));
        // The content decides the type, not the file name
        $jpeg = $this->file('photo.png', base64_decode(self::JPEG));
        $url = 'media.api.test.pinmeto.com/media/v1/account/';

        $calls = [
            [$url.'locationImage/a%2Fb', ['networks' => 'GOOGLE'], $png, 'image/png', fn() => $api->uploadLocationImage('a/b', $png)],
            [$url.'coverImage?autoApprove=false', ['storeIds' => '1,2', 'networks' => 'GOOGLE,FACEBOOK', 'autoApprove' => 'false'], $jpeg, 'image/jpeg', fn() => $api->uploadCoverImage(['1', '2'], $jpeg, ['GOOGLE', 'FACEBOOK'], false)],
            [$url.'profileImage?autoApprove=true', ['storeIds' => '1', 'networks' => 'FACEBOOK', 'autoApprove' => 'true'], $png, 'image/png', fn() => $api->uploadProfileImage(['1'], $png, ['FACEBOOK'], true)],
        ];

        foreach($calls as [$expected_url, $form, $path, $type, $call]) {
            $this->assertSame(['ok' => true], $call());

            $request = $this->lastRequest();

            $this->assertSame('POST '.$expected_url, $request['method'].' '.$request['url']);
            $this->assertSame('multipart/form-data', $request['content_type']);
            $this->assertSame('Bearer token-app', $request['authorization']);
            $this->assertSame($form, $request['form']);
            $this->assertSame(['image' => ['name' => basename($path), 'type' => $type, 'hash' => md5_file($path)]], $request['files']);
        }
    }

    public function testInvalidValues(): void
    {
        $api = $this->client();
        $image = base64_decode(self::PNG);
        $png = $this->file('image.png', $image);
        $text = $this->file('text.png', 'not an image');
        $large = $this->file('large.png', str_pad($image, 4718593, "\0"));

        $this->assertRejected([
            'missing file' => fn() => $api->uploadLocationImage('8', self::$directory.'/missing.png'),
            'not an image' => fn() => $api->uploadLocationImage('8', $text),
            'large image' => fn() => $api->uploadLocationImage('8', $large),
            'store ID' => fn() => $api->uploadLocationImage('', $png),
            'location network' => fn() => $api->uploadLocationImage('8', $png, ['FACEBOOK']),
            'lowercase network' => fn() => $api->uploadCoverImage(['8'], $png, ['google']),
            'no networks' => fn() => $api->uploadCoverImage(['8'], $png, []),
            'no store IDs' => fn() => $api->uploadProfileImage([], $png, ['GOOGLE']),
        ]);
    }
}
