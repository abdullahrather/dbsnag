<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Answer;
use Dbsnag\Column;
use Dbsnag\Find\Certainty;
use Dbsnag\Find\Finding;
use Dbsnag\Find\Kind;
use Dbsnag\Find\Question;
use Dbsnag\Find\Scan;
use Dbsnag\ForeignKey;
use Dbsnag\Problem;
use Dbsnag\Schema;
use Dbsnag\Settings;
use Dbsnag\Table;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    private const string FILE = '{"tables": {"members": {"town": "city", "code": "? nothing recognised", "payload": {"client.name": "full name", "": "text"}, "extra": "keep"}, "*": {"code": "keep", "town": "keep"}}}';

    public function test_it_knows_what_was_said(): void
    {
        $settings = Settings::parse(self::FILE);

        self::assertSame(Kind::City, $settings->answer('members', 'town'));
        self::assertSame(Answer::Keep, $settings->answer('shops', 'town'));
        self::assertSame(Answer::Keep, $settings->answer('members', 'code'), 'An open question is no answer, so the one for all tables counts.');
        self::assertNull($settings->answer('members', 'other'));
        self::assertSame(Kind::FullName, $settings->answer('members', 'payload', 'client.name'));
        self::assertSame(Answer::Text, $settings->answer('members', 'payload'));
        self::assertNull($settings->answer('members', 'payload', 'client.phone'));
    }

    public function test_only_keeping_or_emptying_counts_for_all_fields_of_a_json_value(): void
    {
        $settings = Settings::parse(self::FILE);

        self::assertSame(Answer::Keep, $settings->answer('members', 'extra', 'a.b'));
        self::assertNull(Settings::parse('{"tables": {"members": {"town": "city"}}}')->answer('members', 'town', 'a.b'));
    }

    public function test_a_person_knows_more_than_the_search(): void
    {
        $scan = new Scan([
            new Finding('members', 'town', null, Kind::LastName, Certainty::Likely, false, ''),
            new Finding('members', 'extra', null, Kind::Phone, Certainty::Sure, false, ''),
            new Finding('members', 'payload', null, Kind::Email, Certainty::Sure, true, ''),
            new Finding('members', 'mail', null, Kind::Email, Certainty::Sure, false, ''),
        ], [], [new Question('members', 'payload', 'client.name', ''), new Question('members', 'born', null, '')]);

        $applied = Settings::parse(self::FILE)->apply($scan);

        self::assertSame(['town: city', 'payload: email', 'mail: email', 'payload: full name'], array_map(static fn (Finding $f): string => "$f->column: {$f->kind->value}", $applied->findings));
        self::assertSame(['born'], array_map(static fn (Question $q): string => $q->column, $applied->questions));
    }

    public function test_open_questions_are_written_beside_the_answers(): void
    {
        $scan = new Scan([], [], [
            new Question('members', 'born', null, 'dates that could be birthdays'), new Question('members', 'payload', 'client.nick', 'nothing recognised, such as "Xx"'),
            new Question('members', 'town', null, ''), new Question('orders', 'data', null, 'long numbers'), new Question('orders', 'data', 'a', 'long numbers'), new Question('7', '8', null, 'long numbers'),
        ]);

        $written = Settings::parse(self::FILE)->with($scan);

        self::assertSame(['members' => ['town' => 'city', 'code' => '? nothing recognised', 'payload' => ['client.name' => 'full name', '' => 'text', 'client.nick' => '? nothing recognised, such as "Xx"'], 'extra' => 'keep', 'born' => '? dates that could be birthdays'],
            '*' => ['code' => 'keep', 'town' => 'keep'], 'orders' => ['data' => ['' => '? long numbers', 'a' => '? long numbers']], 7 => [8 => '? long numbers']], ((array) json_decode($written, true))['tables']);
        self::assertSame($written, Settings::parse($written)->with($scan), 'Writing them again changes nothing.');
    }

    public function test_rows_to_start_with(): void
    {
        $settings = Settings::parse('{"rows": {"members": 100, "shops": "id < 9"}}');

        self::assertSame(['members' => 100, 'shops' => 'id < 9'], $settings->rows);
        self::assertSame(['rows' => ['members' => 100, 'shops' => 'id < 9'], 'tables' => []], json_decode($settings->with(new Scan([], [])), true));
    }

    public function test_links_a_person_named(): void
    {
        $column = static fn (string $name): Column => new Column($name, 'int', null, true, false, '');
        $schema = new Schema(['a' => new Table('a', ['id' => $column('id')], ['id'], [], []), 'b' => new Table('b', ['a' => $column('a'), 'x' => $column('x'), 'y' => $column('y')], [], [], [])], []);
        $settings = Settings::parse('{"links": {"b.a": "a.id", "b.x": "no", "b.y": "? a.id"}}');

        self::assertEquals([new ForeignKey('', ['a'], 'a', ['id'], false)], $settings->link($schema)->tables['b']->foreignKeys);
        self::assertSame(['b.y' => 'a.id', 'b.z' => 'a.id'], $settings->openLinks(['b.a' => 'a.id', 'b.x' => 'a.id', 'b.y' => 'a.id', 'b.z' => 'a.id']));
        self::assertSame(['b.a' => 'a.id', 'b.x' => 'no', 'b.y' => '? a.id', 'b.z' => '? a.id'], ((array) json_decode($settings->with(new Scan([], []), ['b.y' => 'a.id', 'b.z' => 'a.id']), true))['links']);

        $this->expectExceptionMessage('The settings name the link b.a to c.id, but there is no c.id.');
        Settings::parse('{"links": {"b.a": "c.id"}}')->link($schema);
    }

    #[DataProvider('mistakes')]
    public function test_mistakes_are_explained(string $json, string $message): void
    {
        $this->expectException(Problem::class);
        $this->expectExceptionMessage($message);
        Settings::parse($json);
    }

    /** @return iterable<string, array{string, string}> */
    public static function mistakes(): iterable
    {
        yield 'no JSON' => ['{', 'no valid JSON'];
        yield 'something else' => ['{"table": {}}', 'have to look like'];
        yield 'a link to nowhere' => ['{"links": {"orders.customer_id": "customers"}}', 'The link of orders.customer_id has to name a table and its column'];
        yield 'an exception without a reason' => ['{"allowed": {"shops.owner": ""}}', 'Say why real values may stay in shops.owner.'];
        yield 'too few rows' => ['{"rows": {"members": -1}}', 'The rows of members to start with have to be a number'];
        yield 'rows without a condition' => ['{"rows": {"members": " "}}', 'The rows of members to start with have to be a number'];
        yield 'no columns' => ['{"tables": {"members": "keep"}}', 'have to name its columns'];
        yield 'a wrong word' => ['{"tables": {"members": {"town": "citty"}}}', "I don't understand the setting of members.town. It can be one of: keep, text, filler, empty, email"];
        yield 'no word' => ['{"tables": {"members": {"town": {"a": 1}}}}', "I don't understand the setting of members.town."];
    }
}
