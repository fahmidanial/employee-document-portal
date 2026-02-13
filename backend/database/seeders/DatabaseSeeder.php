<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\DocumentCategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $departments = collect(['Human Resources', 'Finance', 'Information Technology', 'Marketing', 'Operations'])
            ->map(function ($name) {
                return Department::firstOrCreate(['name' => $name]);
            });

        $categories = collect(['Policy', 'Report', 'Template', 'Guide', 'Form', 'Other'])
            ->map(function ($title) {
                return DocumentCategory::firstOrCreate(
                    ['title' => $title],
                    ['description' => $title . ' Description']
                );
            });

        User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'department_id' => null,
            'role' => 'admin',
        ]);

        $departments->take(4)->each(function ($dept) {
            User::factory()->create([
                'name' => $dept->name . ' Manager',
                'email' => strtolower(str_replace(' ', '.', $dept->name)) . '.manager@example.com',
                'password' => Hash::make('password'),
                'department_id' => $dept->id,
                'role' => 'manager',
            ]);
        });

        User::factory()->count(7)->create([
            'password' => Hash::make('password'),
            'role' => 'employee',
        ]);

        // Documents: 30 total with exact 50/30/20 split
        Document::factory()->count(15)->create(['access_level' => 'public']);     // 50%
        Document::factory()->count(9)->create(['access_level' => 'department']);  // 30%
        Document::factory()->count(6)->create(['access_level' => 'private']);     // 20%

        $documents = Document::query()->with('uploader')->get();

        if ($documents->isNotEmpty()) {
            $documents->take(20)->each(function (Document $document): void {
                DocumentActivity::create([
                    'user_id' => $document->uploaded_by,
                    'document_id' => $document->id,
                    'action' => fake()->randomElement(['uploaded', 'updated', 'downloaded']),
                    'metadata' => [
                        'title' => $document->title,
                        'file_name' => $document->file_name,
                    ],
                ]);
            });
        }
    }
}
