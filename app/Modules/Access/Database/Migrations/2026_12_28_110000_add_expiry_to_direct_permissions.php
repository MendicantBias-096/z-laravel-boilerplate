<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('model_has_permissions', function (Blueprint $table): void {
            // El último día que vale; vacío es sin vencimiento.
            $table->date('expires_on')->nullable()->index();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('granted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('model_has_permissions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('granted_by');
            $table->dropColumn(['expires_on', 'granted_at']);
        });
    }
};
