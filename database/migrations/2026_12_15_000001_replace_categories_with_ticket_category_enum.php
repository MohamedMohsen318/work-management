<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The categories lookup table becomes a PHP enum stored on the ticket itself (App\Enums\TicketCategory).
 * Every ticket keeps the category it had: the value is copied from categories.name through the old category_id.
 * A category name the enum does not know stops the migration before anything is changed.
 */
return new class extends Migration
{
    /** The old categories.name => the new enum value, in the order the seeder created them. */
    private const MAP = [
        'Incident' => 'incident',
        'Integration' => 'integration',
        'Enhancement' => 'enhancement',
        'Service Request' => 'service_request',
        'Bug' => 'bug',
        'Change Request' => 'change_request',
        'Support' => 'support',
        'Feature Request' => 'feature_request',
        'Access & Permissions' => 'access_permissions',
        'Reporting' => 'reporting',
        'Data & Quality' => 'data_quality',
        'Configuration' => 'configuration',
    ];

    public function up(): void
    {
        // 1. Read-only check first, so an unknown category name aborts before a single table is touched.
        $unknown = [];

        foreach (DB::table('tickets')->leftJoin('categories', 'categories.id', '=', 'tickets.category_id')
            ->select('tickets.id', 'categories.name')->get() as $row) {
            if (! is_string($row->name) || ! array_key_exists($row->name, self::MAP)) {
                $unknown[] = 'ticket #'.$row->id.': '.($row->name ?? 'no row in categories for category_id '.$row->id);
            }
        }

        if ($unknown !== []) {
            throw new RuntimeException(
                "The categories table was not replaced. These tickets hold a category the enum does not know:\n"
                .implode("\n", $unknown)
                ."\nAdd the name to App\Enums\TicketCategory and to MAP in this migration, then run it again. Nothing was changed.",
            );
        }

        // 2. The column, nullable while it is being filled.
        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('category', 40)->nullable()->index();
        });

        foreach (self::MAP as $name => $value) {
            $id = DB::table('categories')->where('name', $name)->value('id');

            if ($id !== null) {
                DB::table('tickets')->where('category_id', $id)->update(['category' => $value]);
            }
        }

        if (DB::table('tickets')->whereNull('category')->exists()) {
            throw new RuntimeException('The backfill left tickets without a category. category_id and the categories table were kept: fix the data and run the migration again.');
        }

        // 3. A ticket always has a category, exactly as it did with category_id.
        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('category', 40)->nullable(false)->change();
        });

        // 4. The link and the table are no longer needed.
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropForeign(['category_id']);
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropColumn('category_id');
        });

        Schema::dropIfExists('categories');
    }

    public function down(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        foreach (array_keys(self::MAP) as $name) {
            DB::table('categories')->insert(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::table('tickets', function (Blueprint $table): void {
            $table->foreignId('category_id')->nullable();
        });

        $unknown = [];

        foreach (DB::table('tickets')->select('id', 'category')->get() as $row) {
            $name = array_search($row->category, self::MAP, true);

            if ($name === false) {
                $unknown[] = 'ticket #'.$row->id.': '.($row->category ?? 'null');

                continue;
            }

            DB::table('tickets')->where('id', $row->id)->update([
                'category_id' => DB::table('categories')->where('name', $name)->value('id'),
            ]);
        }

        if ($unknown !== []) {
            throw new RuntimeException("category_id was not restored. These tickets hold a value the enum does not know:\n".implode("\n", $unknown));
        }

        Schema::table('tickets', function (Blueprint $table): void {
            $table->unsignedBigInteger('category_id')->nullable(false)->change();
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->foreign('category_id')->references('id')->on('categories')->restrictOnDelete();
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropIndex(['category']);
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropColumn('category');
        });
    }
};
