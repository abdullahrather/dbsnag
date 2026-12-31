<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Status;
use App\Models\Project;
use Dbsnag\Database;
use Tests\DatabaseTestCase;

/** DBSNAG_TEST_POSTGRES says where the server is, for example postgres://postgres:root@localhost/postgres */
final class PostgresTest extends DatabaseTestCase
{
    protected const string SERVER = 'DBSNAG_TEST_POSTGRES';

    public function test_a_postgresql_database_is_added_searched_and_copied(): void
    {
        $this->signIn();
        [$source, $target] = [$this->database("CREATE SCHEMA crm; CREATE TABLE crm.people (id int PRIMARY KEY, email text, zz text); INSERT INTO crm.people VALUES (1, 'marlene@firma.de', 'Qovundri')"), $this->database()];

        $this->post('/projects', ['name' => 'Shop', 'kind' => 'oracle', 'source' => $source, 'target' => $target])->assertSessionHasErrors('kind');
        $this->post('/projects', ['name' => 'Shop', 'kind' => 'postgres', 'source' => $source, 'target' => $target])->assertSessionHasNoErrors();
        self::assertStringContainsString('"kind":"postgres"', (string) $this->get('/projects/1/edit')->assertOk()->getContent());

        $this->post('/projects/1/runs', ['kind' => 'scan']);
        $project = Project::query()->findOrFail(1);
        self::assertSame('crm.people', data_get($project->scan, 'questions.0.table'));
        $this->put('/projects/1/columns', ['places' => [['table' => 'crm.people', 'column' => 'zz']], 'answer' => 'last name'])->assertSessionHasNoErrors();
        foreach ([1, 2] as $time) {
            $this->post('/projects/1/runs', ['kind' => 'copy']);
            $run = $project->runs()->firstOrFail();
            self::assertSame(Status::Done, $run->status, $run->log);
        }
        self::assertStringNotContainsString('firma', json_encode(Database::target(Project::address($project->target))->rows('SELECT * FROM crm.people'), JSON_THROW_ON_ERROR));
    }

    public function test_databases_saved_before_there_was_a_choice_are_mysql(): void
    {
        self::assertSame('mysql://u:p@h:3306/shop', Project::url(['host' => 'h', 'port' => 3306, 'database' => 'shop', 'user' => 'u', 'password' => 'p']));
    }
}
