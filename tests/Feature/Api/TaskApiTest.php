<?php

use App\Models\Task;
use App\Models\User;
use App\Enums\TaskStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function actingAsUser(?User $user = null): User
{
    $user ??= User::factory()->create();

    Sanctum::actingAs($user, ['*'], 'web');

    return $user;
}

test('login returns authenticated user', function () {
    User::factory()->create([
        'email' => 'login@example.com',
        'password' => 'password',
    ]);

    sanctumFrontend()
        ->postJson('/api/auth/login', [
            'email' => 'login@example.com',
            'password' => 'password',
        ])
        ->assertSuccessful()
        ->assertJsonPath('user.email', 'login@example.com');
});

test('login returns validation error for invalid credentials', function () {
    User::factory()->create([
        'email' => 'login@example.com',
        'password' => 'password',
    ]);

    sanctumFrontend()
        ->postJson('/api/auth/login', [
            'email' => 'login@example.com',
            'password' => 'wrong-password',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

test('unauthenticated requests return 401 json response', function () {
    $this->getJson('/api/user')
        ->assertUnauthorized()
        ->assertJson(['message' => 'Unauthenticated.']);
});

test('authenticated user can fetch profile', function () {
    $user = actingAsUser();

    $this->getJson('/api/user')
        ->assertSuccessful()
        ->assertJsonPath('email', $user->email);
});

test('user sees only own tasks', function () {
    $user = actingAsUser();
    $otherUser = User::factory()->create();

    Task::factory()->count(2)->create(['user_id' => $user->id]);
    Task::factory()->count(3)->create(['user_id' => $otherUser->id]);

    $response = $this->getJson('/api/tasks');

    $response
        ->assertSuccessful()
        ->assertJsonCount(2, 'data');
});

test('admin sees all tasks', function () {
    $admin = User::factory()->admin()->create();
    Sanctum::actingAs($admin, ['*'], 'web');

    Task::factory()->count(2)->create();
    Task::factory()->count(3)->create();

    $this->getJson('/api/tasks')
        ->assertSuccessful()
        ->assertJsonCount(5, 'data');
});

test('tasks can be filtered searched and paginated', function () {
    $user = actingAsUser();

    Task::factory()->create([
        'user_id' => $user->id,
        'title' => 'Buy groceries',
        'status' => TaskStatus::Pending,
    ]);

    Task::factory()->create([
        'user_id' => $user->id,
        'title' => 'Write report',
        'status' => TaskStatus::Completed,
    ]);

    $this->getJson('/api/tasks?search=groceries&status=pending&per_page=1')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Buy groceries')
        ->assertJsonPath('meta.per_page', 1);
});

test('user can create task', function () {
    $user = actingAsUser();

    $response = $this->postJson('/api/tasks', [
        'title' => 'New task',
        'description' => 'Details',
        'due_date' => '2026-12-31',
        'status' => TaskStatus::Pending->value,
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('title', 'New task')
        ->assertJsonPath('user_id', $user->id);

    $this->assertDatabaseHas('tasks', [
        'title' => 'New task',
        'user_id' => $user->id,
    ]);
});

test('owner can update and delete task', function () {
    $user = actingAsUser();
    $task = Task::factory()->create(['user_id' => $user->id]);

    $this->putJson("/api/tasks/{$task->id}", [
        'title' => 'Updated title',
        'status' => TaskStatus::InProgress->value,
    ])
        ->assertSuccessful()
        ->assertJsonPath('title', 'Updated title');

    $this->deleteJson("/api/tasks/{$task->id}")
        ->assertSuccessful();

    $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
});

test('user cannot update another users task', function () {
    $user = actingAsUser();
    $task = Task::factory()->create();

    $this->putJson("/api/tasks/{$task->id}", [
        'title' => 'Blocked update',
    ])
        ->assertForbidden();
});

test('user cannot delete another users task', function () {
    $user = actingAsUser();
    $task = Task::factory()->create();

    $this->deleteJson("/api/tasks/{$task->id}")
        ->assertForbidden();
});

test('admin can update and delete any task', function () {
    $admin = User::factory()->admin()->create();
    Sanctum::actingAs($admin, ['*'], 'web');

    $task = Task::factory()->create();

    $this->putJson("/api/tasks/{$task->id}", [
        'title' => 'Admin updated',
    ])
        ->assertSuccessful()
        ->assertJsonPath('title', 'Admin updated');

    $this->deleteJson("/api/tasks/{$task->id}")
        ->assertSuccessful();
});

test('task creation validates required fields', function () {
    actingAsUser();

    $this->postJson('/api/tasks', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'status']);
});

test('missing task returns 404 json response', function () {
    actingAsUser();

    $this->getJson('/api/tasks/999')
        ->assertNotFound()
        ->assertJson(['message' => 'Resource not found.']);
});

test('task resource includes permission flags', function () {
    $user = actingAsUser();
    $task = Task::factory()->create(['user_id' => $user->id]);

    $this->getJson("/api/tasks/{$task->id}")
        ->assertSuccessful()
        ->assertJsonPath('can.update', true)
        ->assertJsonPath('can.delete', true);
});

test('user cannot view another users task', function () {
    $user = actingAsUser();
    $task = Task::factory()->create();

    $this->getJson("/api/tasks/{$task->id}")
        ->assertForbidden();
});

test('task list hides update and delete permissions for non owners', function () {
    $user = actingAsUser();
    $ownTask = Task::factory()->create(['user_id' => $user->id]);
    $otherTask = Task::factory()->create();

    $response = $this->getJson('/api/tasks');

    $response->assertSuccessful();

    $data = collect($response->json('data'));

    expect($data->firstWhere('id', $ownTask->id)['can']['update'])->toBeTrue();
    expect($data->firstWhere('id', $otherTask->id))->toBeNull();
});

test('blocked user cannot update or delete own task', function () {
    $user = User::factory()->blocked()->create();
    Sanctum::actingAs($user, ['*'], 'web');

    $task = Task::factory()->create(['user_id' => $user->id]);

    $this->putJson("/api/tasks/{$task->id}", [
        'title' => 'Blocked update',
    ])
        ->assertForbidden();

    $this->deleteJson("/api/tasks/{$task->id}")
        ->assertForbidden();
});

test('blocked user task resource hides update and delete permissions', function () {
    $user = User::factory()->blocked()->create();
    Sanctum::actingAs($user, ['*'], 'web');

    $task = Task::factory()->create(['user_id' => $user->id]);

    $this->getJson("/api/tasks/{$task->id}")
        ->assertSuccessful()
        ->assertJsonPath('can.update', false)
        ->assertJsonPath('can.delete', false);
});

test('authenticated user profile includes blocked flag', function () {
    $user = actingAsUser();

    $this->getJson('/api/user')
        ->assertSuccessful()
        ->assertJsonPath('blocked', false);
});

test('logout invalidates session', function () {
    User::factory()->create([
        'email' => 'logout@example.com',
        'password' => 'password',
    ]);

    $client = sanctumFrontend();

    $loginResponse = $client->postJson('/api/auth/login', [
        'email' => 'logout@example.com',
        'password' => 'password',
    ]);
    $loginResponse->assertSuccessful();
    propagateCookiesFromResponse($loginResponse);

    $client
        ->getJson('/api/user')
        ->assertSuccessful()
        ->assertJsonPath('email', 'logout@example.com');

    $logoutResponse = $client->postJson('/api/auth/logout');
    $logoutResponse->assertSuccessful();
    propagateCookiesFromResponse($logoutResponse);

    Auth::forgetGuards();

    $client
        ->getJson('/api/user')
        ->assertUnauthorized();
});
