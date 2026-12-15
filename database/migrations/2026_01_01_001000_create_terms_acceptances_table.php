<?php

use Datalogix\Guardian\Support\Database\GuardianTables;
use Datalogix\GuardianPrivacy\Support\Auth\TermsAcceptances;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return app(TermsAcceptances::class)->connectionName();
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        $tableName = app(TermsAcceptances::class)->table();

        if (GuardianTables::isAlreadyCreated($schema, $tableName, ['fortress_id', 'authenticatable_type', 'authenticatable_id', 'document', 'version', 'content_hash', 'ip_address', 'user_agent', 'accepted_at'])) {
            return;
        }

        $schema->create($tableName, function (Blueprint $table): void {
            $table->id();
            $table->string('fortress_id', 20);
            // A string: the keys of the user may be UUIDs or ULIDs, not only integers.
            $table->string('authenticatable_type');
            $table->string('authenticatable_id', 64);
            $table->string('document', 64);
            $table->string('version', 64);
            // Of the text accepted: `sha256:` and 64 characters, none for a document only linked.
            $table->string('content_hash', 71)->nullable();
            $table->index(['authenticatable_type', 'authenticatable_id', 'document', 'version'], 'guardian_terms_acceptances_user_document_idx');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('accepted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(app(TermsAcceptances::class)->table());
    }
};
