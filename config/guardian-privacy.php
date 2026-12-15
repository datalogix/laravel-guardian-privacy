<?php

return [

    /**
     * 📦 Data Export.
     *
     * Where `dataExportQueue: true` keeps the files it makes (`null` uses the default disk), and for how many
     * hours their link works. `guardian:prune` deletes them after that.
     */
    'data_export' => [
        'disk' => env('GUARDIAN_DATA_EXPORT_DISK'),
        'expire_hours' => (int) env('GUARDIAN_DATA_EXPORT_EXPIRE_HOURS', 24),
    ],

    /**
     * 🗄️ Tables.
     *
     * The table keeping each acceptance of the terms, on the connection of Guardian's tables
     * (`guardian.database_connection`), added by the migration of the plugin. Don't rename them after
     * migrating: the rollback reads these names.
     */
    'tables' => [
        'terms_acceptances' => 'guardian_terms_acceptances',
    ],

    /**
     * 🧱 Columns.
     *
     * The columns of the users table that keep when each user was last active, was warned of the deletion of
     * an inactive account, and was anonymized by `deleteAccountUsing` instead of deleted, added by the
     * migration of the plugin. Don't rename them after migrating: the rollback reads these names.
     */
    'columns' => [
        'last_active_at' => 'last_active_at',
        'inactivity_warned_at' => 'inactivity_warned_at',
        'anonymized_at' => 'anonymized_at',
    ],

];
