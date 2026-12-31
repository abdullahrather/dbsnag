<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Status;
use App\Models\Project;
use App\Models\Run;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\DatabaseTestCase;

final class ProjectTest extends DatabaseTestCase
{
    public function test_nothing_is_shown_to_strangers(): void
    {
        $this->signIn();
        $project = $this->project();
        $run = $project->runs()->create(['kind' => 'scan']);
        $this->post('/logout');

        foreach (['/', '/projects/create', "/projects/$project->id", "/projects/$project->id/edit", "/runs/$run->id"] as $page) {
            $this->get($page)->assertRedirect('/login');
        }
        $this->post("/projects/$project->id/runs", ['kind' => 'scan'])->assertRedirect('/login');
        $this->delete("/projects/$project->id")->assertRedirect('/login');
        $this->assertModelExists($project);
    }

    public function test_a_database_is_added_when_both_addresses_work(): void
    {
        $this->signIn();
        [$source, $target] = [$this->database(), $this->database()];

        $this->post('/projects', ['name' => 'Shop', 'kind' => 'mysql', 'source' => $source, 'target' => [...$target, 'password' => 'wrong']])->assertSessionHasErrors('target.host');
        $this->post('/projects', ['name' => 'Shop', 'kind' => 'mysql', 'source' => $source, 'target' => $this->database('CREATE TABLE precious (id INT)')])->assertSessionHasErrors('target.host');
        self::assertSame(0, Project::query()->count());

        $this->post('/projects', ['name' => 'Shop', 'kind' => 'mysql', 'source' => $source, 'target' => $target])->assertSessionHasNoErrors()->assertRedirect('/projects/1');
        $raw = json_encode(DB::table('projects')->first(), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($source['database'], $raw, 'Addresses are kept encrypted.');
        $page = (string) $this->get('/projects/1/edit')->assertOk()->getContent();
        self::assertStringContainsString($source['database'], $page);
        self::assertStringNotContainsString('&quot;password&quot;', $page);
        self::assertStringNotContainsString('"password"', $page);
    }

    public function test_a_password_never_goes_to_another_server(): void
    {
        $this->signIn();
        $project = $this->project();
        $data = ['name' => 'Renamed', 'kind' => 'mysql', 'source' => [...$project->source, 'password' => ''], 'target' => [...$project->target, 'password' => '']];

        $this->put("/projects/$project->id", $data)->assertSessionHasNoErrors();
        self::assertSame('Renamed', $project->refresh()->name);
        $before = $project->source;
        $this->put("/projects/$project->id", [...$data, 'source' => [...$data['source'], 'host' => 'elsewhere.example']])->assertSessionHasErrors('source.password');
        self::assertSame($before, $project->refresh()->source);
    }

    public function test_it_looks_for_personal_data(): void
    {
        $this->signIn();
        $project = $this->project("CREATE TABLE people (id INT PRIMARY KEY, email VARCHAR(90), zz VARCHAR(90)); INSERT INTO people VALUES (1, 'marlene@firma.de', 'Qovundri')");

        $this->post("/projects/$project->id/runs", ['kind' => 'scan'])->assertRedirect('/runs/1');

        $run = Run::query()->findOrFail(1);
        self::assertSame(Status::Done, $run->status, $run->log);
        self::assertStringStartsWith("people\n", $run->log);
        self::assertStringEndsWith("such as \"Xxxxxxxx\"\n\n", $run->log);
        $scan = $project->refresh()->scan;
        self::assertSame('email', data_get($scan, 'findings.0.kind'));
        self::assertSame('zz', data_get($scan, 'questions.0.column'));
        self::assertStringNotContainsString('firma', (string) $this->get("/projects/$project->id")->assertOk()->getContent());
        $this->get('/runs/1')->assertOk();
        self::assertDirectoryDoesNotExist(storage_path('app/private/run-1'));
    }

    public function test_only_one_run_at_a_time_and_it_can_be_stopped(): void
    {
        Queue::fake();
        $this->signIn();
        $project = $this->project();

        $this->post("/projects/$project->id/runs", ['kind' => 'scan'])->assertRedirect('/runs/1');
        $this->post("/projects/$project->id/runs", ['kind' => 'scan'])->assertRedirect('/runs/1');
        self::assertSame(1, Run::query()->count());
        $this->delete("/projects/$project->id")->assertConflict();

        $this->post('/runs/1/stop');
        self::assertSame(Status::Stopped, Run::query()->findOrFail(1)->status);
        $this->delete("/projects/$project->id")->assertRedirect('/');
        self::assertSame(0, Run::query()->count());
    }

    public function test_what_was_running_at_a_shutdown_has_failed(): void
    {
        $project = $this->project();
        foreach ([Status::Running, Status::Waiting, Status::Done] as $status) {
            $project->runs()->make(['kind' => 'scan'])->forceFill(['status' => $status])->save();
        }

        $this->artisan('runs:recover');

        self::assertSame([Status::Failed, Status::Waiting, Status::Done], Run::query()->orderBy('id')->get()->map(static fn (Run $run): Status => $run->status)->all());
    }
}
