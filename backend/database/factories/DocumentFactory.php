<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\DocumentCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Document>
 */
class DocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $documentPrefixes = [
            'Polisi',
            'Garis Panduan',
            'Prosedur',
            'Laporan',
            'Borang',
            'Surat',
            'Memo',
            'Minit Mesyuarat',
            'Pekeliling',
            'Arahan'
        ];

        $documentTopics = [
            'Pengurusan Sumber Manusia',
            'Kewangan',
            'Teknologi Maklumat',
            'Pemasaran',
            'Operasi',
            'Keselamatan',
            'Latihan',
            'Prestasi',
            'Cuti Tahunan',
            'Perjalanan',
            'Pembelian',
            'Kontrak',
            'Gaji'
        ];

        $fileTypes = ['pdf', 'docx', 'xlsx', 'jpg', 'png'];
        $selectedType = fake()->randomElement($fileTypes);

        return [
            'title' => fake()->randomElement($documentPrefixes) . ' ' . fake()->randomElement($documentTopics) . ' ' . fake()->year(),
            'description' => 'Dokumen ' . fake()->randomElement($documentTopics) . ' untuk rujukan kakitangan.',
            'file_name' => fake()->slug(3) . '.' . $selectedType,
            'file_path' => 'documents/' . fake()->uuid() . '.' . $selectedType,
            'file_type' => $selectedType,
            'file_size' => fake()->numberBetween(1024, 10485760), // 1KB to 10MB
            'category_id' => DocumentCategory::inRandomOrder()->first()?->id ?? throw new \RuntimeException('No document categories exist. Run DatabaseSeeder first.'),
            'department_id' => Department::inRandomOrder()->first()?->id ?? throw new \RuntimeException('No departments exist. Run DatabaseSeeder first.'),
            'uploaded_by' => User::inRandomOrder()->first()?->id ?? throw new \RuntimeException('No users exist. Run DatabaseSeeder first.'),
            'access_level' => fake()->randomElement([
                'public',
                'public',
                'public',
                'public',
                'public',  // 50%
                'department',
                'department',
                'department',           // 30%
                'private',
                'private'                                // 20%
            ]),
            'download_count' => fake()->numberBetween(0, 100),
        ];
    }
}
