<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\services\DuplicateFileService;
use Codeception\Test\Unit;

class DuplicateFileServiceTest extends Unit
{
    public function testGroupsOnlyIdenticalFilesAndKeepsTheOldestUntrackedCopy(): void
    {
        $groups = DuplicateFileService::groupFilesByChecksum([
            $this->file('old', 'report.pdf', 'same', '2026-01-01T00:00:00Z'),
            $this->file('new', 'report-copy.pdf', 'same', '2026-02-01T00:00:00Z'),
            $this->file('different', 'other.pdf', 'different', '2026-03-01T00:00:00Z'),
            $this->file('folder', 'OLD', 'same', '2026-01-01T00:00:00Z', 'application/vnd.google-apps.folder'),
            $this->file('links', 'links.txt', 'same', '2026-01-01T00:00:00Z'),
        ], []);

        $this->assertCount(1, $groups);
        $this->assertSame('old', $groups[0]['keep']['id']);
        $this->assertSame('new', $groups[0]['duplicates'][0]['file']['id']);
        $this->assertTrue($groups[0]['duplicates'][0]['removable']);
    }

    public function testPrefersAndProtectsCurrentVersionFiles(): void
    {
        $groups = DuplicateFileService::groupFilesByChecksum([
            $this->file('current', 'report.pdf', 'same', '2026-02-01T00:00:00Z'),
            $this->file('tracked-copy', 'report-copy.pdf', 'same', '2026-03-01T00:00:00Z'),
            $this->file('extra', 'report-extra.pdf', 'same', '2026-04-01T00:00:00Z'),
        ], ['current', 'tracked-copy']);

        $this->assertSame('current', $groups[0]['keep']['id']);
        $this->assertSame(
            ['tracked-copy', 'extra'],
            array_column(array_column($groups[0]['duplicates'], 'file'), 'id'),
        );
        $this->assertFalse($groups[0]['duplicates'][0]['removable']);
        $this->assertTrue($groups[0]['duplicates'][1]['removable']);
    }

    private function file(
        string $id,
        string $name,
        string $checksum,
        string $createdTime,
        string $mimeType = 'application/pdf',
    ): array {
        return [
            'id' => $id,
            'name' => $name,
            'mimeType' => $mimeType,
            'md5Checksum' => $checksum,
            'createdTime' => $createdTime,
        ];
    }
}
