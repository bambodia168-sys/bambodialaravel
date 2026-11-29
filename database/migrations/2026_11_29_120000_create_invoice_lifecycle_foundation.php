<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $driver=DB::getDriverName();
        if (!in_array($driver,['mysql','sqlite'],true)) {
            throw new RuntimeException('Unsupported invoice lifecycle database engine.');
        }
        // MySQL DDL implicitly commits. Reject the known binary-log/trigger
        // privilege mismatch before any table creation; never change server
        // variables or grant privileges from an application migration.
        if ($driver==='mysql') {
            $settings=DB::selectOne('SELECT @@global.log_bin AS binary_logging, @@global.log_bin_trust_function_creators AS trusted_creators');
            if ((int)$settings->binary_logging===1 && (int)$settings->trusted_creators!==1) {
                $directGlobalSuper=false;
                foreach (DB::select('SHOW GRANTS FOR CURRENT_USER') as $row) {
                    $grant=strtoupper((string)array_values((array)$row)[0]);
                    if (preg_match('/^GRANT (.+) ON \\*\\.\\* TO /D',$grant,$parts)) {
                        $privileges=array_map('trim',explode(',',$parts[1]));
                        if (in_array('SUPER',$privileges,true) || in_array('ALL PRIVILEGES',$privileges,true)) {
                            $directGlobalSuper=true;
                        }
                    }
                }
                if (!$directGlobalSuper) {
                    throw new RuntimeException('MySQL trigger creation requires an approved migration principal when binary logging is enabled. No schema changes made.');
                }
            }
        }
        // Reserve forever, not a sequence. Historical invoice numbers stay unique
        // in the original table; the issuer must reconcile both before activation.
        Schema::create('marketplace_invoice_number_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('marketplace_invoice_id');
            $table->unique('marketplace_invoice_id','invoice_reservation_invoice_unique');
            $table->foreign('marketplace_invoice_id','invoice_reservation_invoice_fk')
                ->references('id')->on('marketplace_invoices')->restrictOnDelete();
            $table->string('invoice_number',14)->unique();
            $table->timestamp('reserved_at');
        });
        Schema::create('marketplace_invoice_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('marketplace_invoice_id')->unique();
            $table->foreign('marketplace_invoice_id','invoice_snapshot_reservation_fk')
                ->references('marketplace_invoice_id')->on('marketplace_invoice_number_reservations')->restrictOnDelete();
            // Original ownership is immutable and queryable without decrypting billing data.
            $table->foreignId('issuer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('schema_version');
            $table->longText('payload'); // encrypted canonical JSON; never render raw input
            $table->char('payload_sha256',64);
            $table->timestamp('sealed_at');
        });
        Schema::create('marketplace_invoice_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('marketplace_invoice_id');
            $table->foreign('marketplace_invoice_id','invoice_document_snapshot_fk')
                ->references('marketplace_invoice_id')->on('marketplace_invoice_snapshots')->restrictOnDelete();
            $table->string('kind',16); // original or void; successful artifacts only
            $table->string('storage_disk',32);
            $table->string('storage_key',255);
            $table->char('content_sha256',64);
            $table->unsignedBigInteger('byte_size');
            $table->string('template_version',64);
            $table->timestamp('generated_at');
            $table->unique(['marketplace_invoice_id','kind'],'invoice_document_kind_unique');
        });
        Schema::create('marketplace_invoice_voids', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('marketplace_invoice_id')->unique();
            $table->foreign('marketplace_invoice_id','invoice_void_snapshot_fk')
                ->references('marketplace_invoice_id')->on('marketplace_invoice_snapshots')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('reason'); // encrypted
            $table->timestamp('voided_at');
        });
        Schema::create('marketplace_invoice_outbox', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('marketplace_invoice_id');
            $table->foreign('marketplace_invoice_id','invoice_outbox_snapshot_fk')
                ->references('marketplace_invoice_id')->on('marketplace_invoice_snapshots')->restrictOnDelete();
            $table->string('kind',32);
            $table->char('dedupe_key',64)->unique();
            $table->longText('payload'); // encrypted, no worker registered in 4F.2A
            $table->string('state',16)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('leased_until')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('last_error_code',64)->nullable();
            $table->timestamps();
            $table->index(['state','available_at','id'],'invoice_outbox_ready_idx');
        });

        // Database-level append-only protection, including query-builder writes.
        // Explicitly supported engines match the acceptance matrix.
        foreach ([
            'marketplace_invoice_number_reservations'=>'inv_reservation',
            'marketplace_invoice_snapshots'=>'inv_snapshot',
            'marketplace_invoice_documents'=>'inv_document',
            'marketplace_invoice_voids'=>'inv_void',
        ] as $table=>$prefix) {
            foreach (['UPDATE','DELETE'] as $action) {
                $name=$prefix.'_no_'.strtolower($action);
                if ($driver==='mysql') {
                    DB::unprepared("CREATE TRIGGER $name BEFORE $action ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Immutable invoice lifecycle record'");
                } else {
                    DB::unprepared("CREATE TRIGGER $name BEFORE $action ON $table FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Immutable invoice lifecycle record'); END");
                }
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve invoice numbering and document history; disable lifecycle features and roll back application code instead.');
    }
};
