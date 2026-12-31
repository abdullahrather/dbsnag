<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Status;
use App\Models\Project;
use App\Models\Run;
use App\Support\Answers;
use Dbsnag\Database;
use Illuminate\Http\UploadedFile;
use Tests\DatabaseTestCase;

final class CopyTest extends DatabaseTestCase
{
    private const string PEOPLE = "CREATE TABLE people (id INT PRIMARY KEY, email VARCHAR(90), zz VARCHAR(90), extra JSON); INSERT INTO people VALUES (1, 'marlene@firma.de', 'Qovundri', '{\"yy\": \"Zemblorix\"}'), (2, 'tobias@firma.de', 'Trelvok', '{\"yy\": \"Ombradil\"}')";

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        $this->project = $this->project(self::PEOPLE);
    }

    private function start(string $kind): Run
    {
        $this->post("/projects/{$this->project->id}/runs", ['kind' => $kind]);
        $this->project->refresh();

        return $this->project->runs()->firstOrFail();
    }

    private function say(?string $answer, string $column, ?string $path = null): void
    {
        $this->put("/projects/{$this->project->id}/columns", ['places' => [['table' => 'people', 'column' => $column, 'path' => $path]], 'answer' => $answer])->assertSessionHasNoErrors();
        $this->project->refresh();
    }

    /** @return list<string> */
    private function open(): array
    {
        return array_values(array_map(static fn (array $place): string => $place['column'].($place['path'] ?? ''), array_filter((new Answers($this->project))->places(), static fn (array $place): bool => $place['isOpen'])));
    }

    public function test_a_copy_is_made_once_every_question_is_answered(): void
    {
        $this->start('scan');
        self::assertSame(['extrayy', 'zz'], $this->open());
        self::assertSame(Status::Asked, $this->start('copy')->status);

        $this->say('last name', 'zz');
        $this->say('keep', 'extra', 'yy');
        self::assertSame([], $this->open());
        $run = $this->start('copy');
        self::assertSame(Status::Done, $run->status, $run->log);
        self::assertSame('clean', $run->report['result'] ?? null);
        $this->get("/runs/$run->id")->assertOk();
        $copy = Database::target(Project::address($this->project->target));
        self::assertStringNotContainsString('firma', json_encode($copy->rows('SELECT * FROM people'), JSON_THROW_ON_ERROR));

        // Once more into the same database
        self::assertSame(Status::Done, $this->start('copy')->status);
    }

    public function test_answers_can_be_changed_and_taken_back(): void
    {
        $this->start('scan');
        $this->say('keep', 'extra', 'yy');
        $this->say('filler', 'extra');
        self::assertSame(['people' => ['extra' => ['yy' => 'keep', '' => 'filler']]], $this->project->settings['tables'] ?? null);
        $this->say(null, 'extra', 'yy');
        self::assertSame(['people' => ['extra' => 'filler']], $this->project->settings['tables'] ?? null);
        $this->say(null, 'extra');
        self::assertSame([], $this->project->settings);

        $this->put("/projects/{$this->project->id}/columns", ['places' => [['table' => 'people', 'column' => 'zz']], 'answer' => 'nonsense'])->assertSessionHasErrors('answer');
    }

    public function test_a_new_column_asks_before_the_next_copy(): void
    {
        $this->start('scan');
        $this->say('keep', 'zz');
        $this->say('keep', 'extra');
        Database::target(Project::address($this->project->source))->run("ALTER TABLE people ADD ww VARCHAR(90) DEFAULT 'Yarnovik'");

        $run = $this->start('copy');

        self::assertSame(Status::Asked, $run->status);
        self::assertSame(['ww'], $this->open());
    }

    public function test_real_values_left_are_shown_and_can_be_allowed(): void
    {
        Database::target(Project::address($this->project->source))->run("UPDATE people SET zz = 'marlene@firma.de' WHERE id = 1");
        $this->start('scan');
        $this->say('keep', 'zz');
        $this->say('keep', 'extra');

        $run = $this->start('copy');
        self::assertSame(Status::Left, $run->status);
        self::assertSame('people.zz', data_get($run->report, 'left.0.place'));

        $this->put("/projects/{$this->project->id}/allowed", ['place' => 'people.zz', 'reason' => 'it is on our website']);
        self::assertSame(Status::Done, $this->start('copy')->status);
    }

    public function test_a_smaller_copy(): void
    {
        $this->start('scan');
        $this->say('keep', 'zz');
        $this->say('keep', 'extra');
        $rows = fn (string $which) => $this->put("/projects/{$this->project->id}/rows", ['rows' => [['table' => 'people', 'which' => $which]]]);

        $rows(' ')->assertSessionHasErrors();
        $rows('email LIKE \'tobias%\'')->assertSessionHasNoErrors();
        $this->project->refresh();
        self::assertSame(Status::Done, $this->start('copy')->status);
        self::assertSame(['2'], array_column(Database::target(Project::address($this->project->target))->rows('SELECT id FROM people'), 'id'));
    }

    public function test_the_settings_can_be_taken_to_a_terminal_and_back(): void
    {
        $this->start('scan');
        $this->say('keep', 'zz');
        $json = (string) $this->get("/projects/{$this->project->id}/dbsnag.json")->assertOk()->getContent();
        $this->say(null, 'zz');

        $upload = fn (string $text) => $this->post("/projects/{$this->project->id}/settings", ['file' => UploadedFile::fake()->createWithContent('dbsnag.json', $text)]);
        $upload('{"tables": {"people": {"zz": "nonsense"}}}')->assertSessionHasErrors('file');
        $upload('[')->assertSessionHasErrors('file');
        $upload($json)->assertSessionHasNoErrors();

        self::assertSame(['people' => ['zz' => 'keep']], $this->project->refresh()->settings['tables'] ?? null);
    }

    public function test_links_are_confirmed(): void
    {
        $this->project->forceFill(['settings' => ['rows' => ['people' => 1]], 'scan' => ['links' => [['from' => 'orders.person', 'to' => 'people.id']]]])->save();
        self::assertSame(1, (new Answers($this->project))->countOpen());

        $this->put("/projects/{$this->project->id}/links", ['from' => 'orders.person', 'to' => 'nonsense'])->assertSessionHasErrors('to');
        $this->put("/projects/{$this->project->id}/links", ['from' => 'orders.person', 'to' => 'no'])->assertSessionHasNoErrors();

        self::assertSame(0, (new Answers($this->project->refresh()))->countOpen());
    }
}
