<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Ministry;
use App\Models\ScreeningQuestion;
use App\Models\Volunteer;
use Illuminate\Database\Seeder;

/**
 * Demo data for local development only. Production data comes from the
 * legacy SQL Server migration.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $areas = [
            ['Food Pantry', 'Pantry'],
            ['Clothing Closet', 'Pantry'],
            ['Front Desk', 'Office'],
            ['Phone Clearinghouse', 'Office'],
            ['Data Entry', 'Office'],
            ['Life Skills Class', 'Classes'],
            ['Mentoring', 'Classes'],
            ['Facilities', 'Other'],
            ['Special Event', 'Other'],
        ];

        foreach ($areas as $i => [$name, $category]) {
            Ministry::firstOrCreate(['name' => $name], ['category' => $category, 'sort_order' => $i]);
        }

        ScreeningQuestion::firstOrCreate(
            ['question' => 'Are you feeling well enough to serve today?'],
            [
                'expected_answer' => true,
                'sort_order' => 1,
                'failure_message' => 'Thank you for letting us know. Please rest up and come back another day.',
            ],
        );

        Announcement::firstOrCreate(
            ['title' => 'Welcome!'],
            ['body' => '<p>Thank you for serving with us today. Please remember to <strong>check out</strong> when you leave.</p>'],
        );

        if (Volunteer::count() === 0) {
            $pantry = Ministry::where('name', 'Food Pantry')->first();
            Volunteer::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe', 'badge_code' => 'V0001', 'default_ministry_id' => $pantry->id]);
            Volunteer::factory()->create(['first_name' => 'John', 'last_name' => 'Smith', 'badge_code' => 'V0002']);
            Volunteer::factory()->count(20)->create();
        }
    }
}
