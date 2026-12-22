<?php

declare(strict_types=1);

use App\Enums\OrganizationRole;
use App\Models\Category;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\CommissionRuleService;
use App\Services\SellerAccountService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

$root = dirname(__DIR__, 2);
$database = $argv[1] ?? '';

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
putenv('DB_CONNECTION=sqlite');
$_ENV['DB_CONNECTION'] = 'sqlite';
$_SERVER['DB_CONNECTION'] = 'sqlite';
putenv('DB_DATABASE='.$database);
$_ENV['DB_DATABASE'] = $database;
$_SERVER['DB_DATABASE'] = $database;
putenv('PAYMENT_PROVIDER=fake');
$_ENV['PAYMENT_PROVIDER'] = 'fake';
$_SERVER['PAYMENT_PROVIDER'] = 'fake';
putenv('PAYMENT_WEBHOOK_SECRET=test-simulated-webhook-secret');
$_ENV['PAYMENT_WEBHOOK_SECRET'] = 'test-simulated-webhook-secret';
putenv('CACHE_STORE=array');
$_ENV['CACHE_STORE'] = 'array';

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Artisan::call('migrate:fresh', ['--force' => true]);

$category = Category::query()->create([
    'name' => 'FX Simulation',
    'slug' => 'fx-simulation',
    'description' => 'Fire, water, and destruction.',
    'sort_order' => 1,
]);
$owner = User::factory()->studio()->create();
$manager = User::factory()->studio()->create();
$organization = Organization::query()->create([
    'name' => 'Hiring Org',
    'slug' => 'hiring-org-concurrent',
    'type' => 'vfx_studio',
]);
OrganizationMember::query()->create([
    'organization_id' => $organization->id,
    'user_id' => $owner->id,
    'role' => OrganizationRole::Owner,
    'is_primary' => true,
]);
OrganizationMember::query()->create([
    'organization_id' => $organization->id,
    'user_id' => $manager->id,
    'role' => OrganizationRole::Admin,
    'is_primary' => false,
]);
$provider = User::factory()->create();
$project = Project::query()->create([
    'owner_user_id' => $owner->id,
    'organization_id' => $organization->id,
    'category_id' => $category->id,
    'title' => 'Concurrent Org Shot',
    'slug' => 'concurrent-org-shot',
    'summary' => 'A sequence used to prove concurrent manager checkout replay.',
    'overview' => 'Overview',
    'requirements' => 'Requirements',
    'project_type' => 'feature',
    'status' => 'open',
    'budget_min' => 800000,
    'budget_max' => 1200000,
    'currency' => 'INR',
    'published_at' => now(),
]);
$proposal = Proposal::query()->create([
    'project_id' => $project->id,
    'user_id' => $provider->id,
    'status' => 'submitted',
    'role_title' => 'Compositor',
    'letter' => 'I can finish the sequence.',
    'estimated_cost' => 640000,
    'currency' => 'INR',
    'payee_type' => 'freelancer',
    'availability' => 'available',
]);
$assignment = app(AssignmentService::class)->accept($proposal, $owner);
$finance = User::factory()->admin()->create();
$finance->forceFill(['finance_admin' => true])->save();
$seller = app(SellerAccountService::class)->startFreelancer($provider);
app(SellerAccountService::class)->applySimulatedVerification($seller, $finance, 'active');
app(CommissionRuleService::class)->activate($finance, 1, 1000);

echo json_encode([
    'assignment_id' => $assignment->id,
    'user_id' => $manager->id,
    'database' => config('database.connections.sqlite.database'),
]), PHP_EOL;
