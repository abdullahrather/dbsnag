<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Document;
use Dbsnag\Find\Certainty;
use Dbsnag\Find\Finding;
use Dbsnag\Find\Kind;
use Dbsnag\Find\Question;
use Dbsnag\Find\Scan;
use Dbsnag\Problem;
use Dbsnag\Prove\Proof;
use PHPUnit\Framework\TestCase;

final class DocumentTest extends TestCase
{
    public function test_json_for_programs(): void
    {
        $data = json_decode($this->document(['log.note' => 2])->json(), true, flags: JSON_THROW_ON_ERROR);

        self::assertIsArray($data);
        self::assertSame(['shop', 'real values left'], [$data['database'], $data['result']]);
        self::assertSame([['table' => 'people', 'column' => 'data', 'path' => 'mail', 'kind' => 'email', 'certainty' => 'sure', 'inside' => true, 'reason' => 'seen']], $data['findings']);
        self::assertSame([['table' => 'people', 'rows' => 9, 'looked_at' => 5, 'copied' => 3]], $data['tables']);
        self::assertSame([['place' => 'log.note', 'number' => 2]], $data['left']);
        self::assertSame([['kind' => 'email', 'number' => 7, 'unchanged' => 0]], $data['replaced']);
    }

    public function test_the_result_in_one_word(): void
    {
        self::assertStringContainsString('"result": "clean"', $this->document([])->json());
        self::assertStringContainsString('"result": "scanned"', Document::of('shop', new Scan([], []), [])->json());
        self::assertStringContainsString('"result": "open questions"', Document::of('shop', new Scan([], [], [new Question('t', 'a', null, 'unclear')]), [])->json());
        self::assertStringContainsString('"result": "open questions"', Document::of('shop', new Scan([], []), ['a.b' => 'c.d'])->json());
    }

    public function test_html_for_people(): void
    {
        $html = $this->document(['<script>alert(1)</script>' => 2])->html();

        self::assertStringContainsString('This copy still holds personal data.', $html);
        self::assertStringContainsString('<td>data › mail</td><td>email in texts</td>', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertDoesNotMatchRegularExpression('~(?:src|href)=|url\(|@import~', $html, 'It loads nothing from elsewhere.');
        $page = new \DOMDocument;
        self::assertTrue($page->loadHTML(str_replace(['<main>', '</main>'], '', $html)));
    }

    public function test_a_file_that_can_not_be_written(): void
    {
        $this->expectException(Problem::class);
        $this->document([])->write('/nowhere/at/all.json');
    }

    /** @param array<string, int> $left */
    private function document(array $left): Document
    {
        return Document::of('shop', new Scan([new Finding('people', 'data', 'mail', Kind::Email, Certainty::Sure, true, 'seen')], ['people' => ['read' => 5, 'all' => 9]]), [], ['people' => 3], new Proof($left, ['email' => ['all' => 7, 'same' => 0]], 4));
    }
}
