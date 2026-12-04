<?php

namespace Tests\Unit;

use App\Services\YouTubeVideo;
use PHPUnit\Framework\TestCase;

class YouTubeVideoTest extends TestCase
{
    public function test_only_valid_youtube_hosts_and_video_ids_generate_embed_urls(): void
    {
        $expected = 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE';
        foreach ([
            'https://www.youtube.com/watch?v=M7lc1UVf-VE',
            'https://youtu.be/M7lc1UVf-VE?si=share',
            'https://www.youtube.com/shorts/M7lc1UVf-VE',
            'https://www.youtube.com/live/M7lc1UVf-VE',
            $expected,
        ] as $url) $this->assertSame($expected, YouTubeVideo::embedUrl($url));
        foreach ([null, '', 'javascript:alert(1)', 'http://youtube.com/watch?v=M7lc1UVf-VE',
            'https://youtube.com.evil.test/watch?v=M7lc1UVf-VE', 'https://evil.test/M7lc1UVf-VE',
            'https://youtu.be/bad', 'https://youtube.com/watch?v[]=M7lc1UVf-VE',
            'https://user@youtube.com/watch?v=M7lc1UVf-VE', 'https://youtube.com:444/watch?v=M7lc1UVf-VE',
        ] as $url) $this->assertNull(YouTubeVideo::embedUrl($url));
    }
}
