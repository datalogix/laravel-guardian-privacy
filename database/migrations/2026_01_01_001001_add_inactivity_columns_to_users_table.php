<?php

use Datalogix\Guardian\Support\Database\GuardianColumns;
use Datalogix\Guardian\Support\Database\UserTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        [$lastActive, $warned, $anonymized] = $this->columns();

        $tables = UserTables::of(__FILE__);
        UserTables::ensureExist($tables);

        foreach ($tables as [$connection, $tableName]) {
            $schema = Schema::connection($connection);

            foreach ([$warned, $anonymized] as $column) {
                if (! $schema->hasColumn($tableName, $column)) {
                    $schema->table($tableName, fn (Blueprint $table): ColumnDefinition => GuardianColumns::mark($table->timestamp($column)->nullable()));
                }
            }

            if ($schema->hasColumn($tableName, $lastActive)) {
                continue;
            }

            $schema->table($tableName, fn (Blueprint $table): ColumnDefinition => GuardianColumns::mark($table->timestamp($lastActive)->nullable()->index()));

            // The users already there count from now: none is inactive on the day of the deploy. Those created
            // afterwards count from their creation until they are used.
            if (! $schema->getConnection()->pretending()) {
                $schema->getConnection()->table($tableName)->update([$lastActive => now()]);
            }
        }
    }

    public function down(): void
    {
        foreach (UserTables::of(__FILE__) as [$connection, $tableName]) {
            $schema = Schema::connection($connection);
            $added = $schema->hasTable($tableName) ? GuardianColumns::marked($schema, $tableName, $this->columns()) : [];

            if ($added !== []) {
                $schema->table($tableName, function (Blueprint $table) use ($added): void {
                    // First: SQLite refuses to drop a column an index still covers.
                    if (in_array($this->columns()[0], $added, true)) {
                        $table->dropIndex([$this->columns()[0]]);
                    }

                    $table->dropColumn($added);
                });
            }
        }
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    protected function columns(): array
    {
        return [
            config('guardian-privacy.columns.last_active_at') ?? 'last_active_at',
            config('guardian-privacy.columns.inactivity_warned_at') ?? 'inactivity_warned_at',
            config('guardian-privacy.columns.anonymized_at') ?? 'anonymized_at',
        ];
    }
};
