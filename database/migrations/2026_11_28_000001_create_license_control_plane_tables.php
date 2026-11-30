<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->dateTime('created_at', 6)->nullable();
        });

        Schema::create('admin_permissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 96)->unique();
            $table->string('description', 255)->nullable();
        });

        Schema::create('admin_user_roles', function (Blueprint $table): void {
            $table->foreignUuid('admin_user_id')->constrained('admin_users')->restrictOnDelete();
            $table->foreignUuid('admin_role_id')->constrained('admin_roles')->restrictOnDelete();
            $table->foreignUuid('granted_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->dateTime('granted_at', 6);
            $table->primary(['admin_user_id', 'admin_role_id']);
        });

        Schema::create('admin_role_permissions', function (Blueprint $table): void {
            $table->foreignUuid('admin_role_id')->constrained('admin_roles')->restrictOnDelete();
            $table->foreignUuid('admin_permission_id')->constrained('admin_permissions')->restrictOnDelete();
            $table->primary(['admin_role_id', 'admin_permission_id']);
        });

        Schema::create('customer_companies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('company_code', 40)->unique();
            $table->string('legal_name', 190);
            $table->string('display_name', 150);
            $table->string('status', 32)->default('pending_verification')->index();
            $table->string('billing_contact_email', 190)->nullable();
            $table->foreignUuid('created_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->dateTime('verified_at', 6)->nullable();
            $table->timestamps(6);
        });

        Schema::create('company_entitlement_balances', function (Blueprint $table): void {
            $table->foreignUuid('company_id')->primary()->constrained('customer_companies')->restrictOnDelete();
            $table->unsignedInteger('entitled_seats')->default(0);
            $table->unsignedInteger('allocated_seats')->default(0);
            $table->unsignedBigInteger('revision')->default(0);
            $table->dateTime('recalculated_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
        });

        Schema::create('customer_admin_principals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('identity_provider', 80);
            $table->string('provider_issuer', 255);
            $table->string('provider_subject', 255);
            $table->string('login_email', 190)->nullable();
            $table->string('display_name', 150)->nullable();
            $table->string('status', 24)->default('active')->index();
            $table->dateTime('created_at', 6);
            $table->dateTime('last_login_at', 6)->nullable();
            $table->unique(['provider_issuer', 'provider_subject'], 'customer_admin_identity_unique');
        });

        Schema::create('customer_admin_memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_admin_principal_id')->constrained('customer_admin_principals')->restrictOnDelete();
            $table->foreignUuid('company_id')->constrained('customer_companies')->restrictOnDelete();
            $table->string('status', 24)->default('active');
            $table->boolean('is_super_admin')->default(false);
            $table->boolean('is_primary')->default(false);
            $table->foreignUuid('granted_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->dateTime('granted_at', 6);
            $table->dateTime('revoked_at', 6)->nullable();
            $table->unique(['customer_admin_principal_id', 'company_id'], 'customer_admin_membership_unique');
            $table->index(['company_id', 'status']);
        });

        DB::statement("ALTER TABLE customer_admin_memberships ADD active_primary_company_id CHAR(36) GENERATED ALWAYS AS (CASE WHEN status = 'active' AND is_super_admin = 1 AND is_primary = 1 THEN company_id ELSE NULL END) STORED");
        DB::statement('CREATE UNIQUE INDEX customer_admin_one_active_primary ON customer_admin_memberships (active_primary_company_id)');

        Schema::create('customer_admin_permissions', function (Blueprint $table): void {
            $table->foreignUuid('customer_admin_membership_id')->constrained('customer_admin_memberships')->restrictOnDelete();
            $table->string('permission_code', 96);
            $table->foreignUuid('granted_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->dateTime('granted_at', 6);
            $table->primary(['customer_admin_membership_id', 'permission_code']);
        });

        Schema::create('instances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_company_id')->constrained('customer_companies')->restrictOnDelete();
            $table->string('instance_id', 100)->unique();
            $table->string('display_name', 150);
            $table->string('customer_reference', 120)->nullable();
            $table->string('status', 24)->default('active')->index();
            $table->foreignUuid('created_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps(6);
            $table->unique(['id', 'customer_company_id'], 'instance_company_pair_unique');
        });

        Schema::create('instance_credentials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('instance_id')->constrained('instances')->restrictOnDelete();
            $table->string('credential_id', 32)->unique();
            $table->char('secret_hash', 64);
            $table->string('pepper_version', 40)->default('v1');
            $table->string('status', 24)->default('active');
            $table->dateTime('valid_from', 6);
            $table->dateTime('valid_until', 6)->nullable();
            $table->dateTime('last_used_at', 6)->nullable();
            $table->foreignUuid('created_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->dateTime('created_at', 6);
            $table->dateTime('revoked_at', 6)->nullable();
            $table->index(['instance_id', 'status', 'valid_until']);
        });

        Schema::create('licenses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_company_id')->constrained('customer_companies')->restrictOnDelete();
            $table->foreignUuid('instance_id')->constrained('instances')->restrictOnDelete();
            $table->string('login_email', 190);
            $table->string('status', 24)->default('pending')->index();
            $table->text('internal_note')->nullable();
            $table->foreignUuid('created_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignUuid('issued_by_customer_admin_membership_id')->nullable()->constrained('customer_admin_memberships')->nullOnDelete();
            $table->dateTime('activated_at', 6)->nullable();
            $table->dateTime('suspended_at', 6)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->timestamps(6);
            $table->unique(['instance_id', 'login_email'], 'license_instance_login_unique');
            $table->unique(['id', 'customer_company_id'], 'license_company_pair_unique');
            $table->index(['customer_company_id', 'status', 'created_at']);
        });

        Schema::create('license_terms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('license_id')->constrained('licenses')->restrictOnDelete();
            $table->unsignedInteger('term_number');
            $table->string('license_type', 16);
            $table->dateTime('starts_at', 6);
            $table->dateTime('expires_at', 6);
            $table->boolean('is_current')->default(true);
            $table->foreignUuid('created_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->dateTime('created_at', 6);
            $table->unique(['license_id', 'term_number'], 'license_term_number_unique');
            $table->index(['license_id', 'is_current', 'expires_at']);
        });
        DB::statement("ALTER TABLE license_terms ADD current_license_id CHAR(36) GENERATED ALWAYS AS (CASE WHEN is_current = 1 THEN license_id ELSE NULL END) STORED");
        DB::statement('CREATE UNIQUE INDEX license_one_current_term ON license_terms (current_license_id)');
        DB::statement("ALTER TABLE license_terms ADD trial_license_id CHAR(36) GENERATED ALWAYS AS (CASE WHEN license_type = 'trial' THEN license_id ELSE NULL END) STORED");
        DB::statement('CREATE UNIQUE INDEX license_one_trial_term ON license_terms (trial_license_id)');
        DB::statement("ALTER TABLE license_terms ADD CONSTRAINT license_term_date_order CHECK (expires_at > starts_at)");

        Schema::create('seat_allocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('customer_companies')->restrictOnDelete();
            $table->foreignUuid('license_id')->unique()->constrained('licenses')->restrictOnDelete();
            $table->string('status', 20)->default('reserved');
            $table->unsignedInteger('quantity')->default(1);
            $table->foreignUuid('allocated_by_customer_admin_membership_id')->nullable()
                ->constrained('customer_admin_memberships', 'id', 'seat_alloc_actor_membership_fk')->nullOnDelete();
            $table->foreignUuid('allocated_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->dateTime('allocated_at', 6);
            $table->dateTime('released_at', 6)->nullable();
            $table->string('release_reason', 255)->nullable();
            $table->index(['company_id', 'status', 'allocated_at']);
        });

        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('customer_companies')->restrictOnDelete();
            $table->foreignUuid('requested_by_customer_admin_membership_id')->nullable()
                ->constrained('customer_admin_memberships', 'id', 'purchase_order_requester_membership_fk')->nullOnDelete();
            $table->foreignUuid('created_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('order_number', 48)->unique();
            $table->string('channel', 24);
            $table->string('status', 32)->default('submitted')->index();
            $table->char('idempotency_key_hash', 64)->nullable()->unique();
            $table->char('currency', 3)->default('USD');
            $table->unsignedBigInteger('total_amount_minor')->default(0);
            $table->json('details')->nullable();
            $table->dateTime('submitted_at', 6)->nullable();
            $table->timestamps(6);
            $table->index(['company_id', 'status', 'created_at']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->string('product_code', 64)->default('user-license');
            $table->unsignedInteger('seat_quantity');
            $table->unsignedBigInteger('unit_amount_minor');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('term_months')->nullable();
            $table->dateTime('created_at', 6);
            $table->index('purchase_order_id');
        });

        Schema::create('purchase_order_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignUuid('reviewer_admin_user_id')->constrained('admin_users')->restrictOnDelete();
            $table->string('decision', 24);
            $table->text('reason');
            $table->dateTime('decided_at', 6);
            $table->index(['purchase_order_id', 'decided_at']);
        });

        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->string('method', 24);
            $table->string('status', 32)->default('pending_verification')->index();
            $table->string('provider_code', 48)->nullable();
            $table->string('provider_transaction_id', 160)->nullable();
            $table->string('bank_code', 40)->nullable();
            $table->char('bank_reference_hmac', 64)->nullable()->unique();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->dateTime('verified_at', 6)->nullable();
            $table->timestamps(6);
            $table->unique(['provider_code', 'provider_transaction_id'], 'provider_payment_reference_unique');
            $table->index(['purchase_order_id', 'status']);
        });

        Schema::create('payment_proofs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_transaction_id')->constrained('payment_transactions')->restrictOnDelete();
            $table->foreignUuid('uploaded_by_customer_admin_membership_id')->nullable()->constrained('customer_admin_memberships')->nullOnDelete();
            $table->string('private_storage_object_id', 255);
            $table->char('content_fingerprint_hmac', 64)->unique();
            $table->string('detected_media_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->string('malware_scan_status', 24)->default('pending');
            $table->string('status', 24)->default('pending_review')->index();
            $table->dateTime('uploaded_at', 6);
            $table->dateTime('retention_until', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->index(['payment_transaction_id', 'status']);
        });

        Schema::create('payment_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_transaction_id')->constrained('payment_transactions')->restrictOnDelete();
            $table->foreignUuid('proof_id')->nullable()->constrained('payment_proofs')->nullOnDelete();
            $table->foreignUuid('reviewer_admin_user_id')->constrained('admin_users')->restrictOnDelete();
            $table->string('decision', 24);
            $table->unsignedBigInteger('verified_amount_minor')->nullable();
            $table->char('currency', 3)->nullable();
            $table->text('reason');
            $table->dateTime('decided_at', 6);
            $table->index(['payment_transaction_id', 'decided_at']);
        });

        Schema::create('gateway_webhook_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider_code', 48);
            $table->string('provider_event_id', 190)->nullable();
            $table->foreignUuid('payment_transaction_id')->nullable()->constrained('payment_transactions')->nullOnDelete();
            $table->char('payload_fingerprint', 64);
            $table->boolean('signature_verified')->default(false);
            $table->string('processing_status', 24)->default('received');
            $table->string('outcome_code', 80)->nullable();
            $table->dateTime('provider_created_at', 6)->nullable();
            $table->dateTime('received_at', 6);
            $table->dateTime('processed_at', 6)->nullable();
            $table->unique(['provider_code', 'provider_event_id'], 'gateway_provider_event_unique');
            $table->index(['payment_transaction_id', 'processing_status'], 'webhook_payment_status_idx');
        });

        Schema::create('entitlement_ledger', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('customer_companies')->restrictOnDelete();
            $table->foreignUuid('purchase_order_line_id')->nullable()->constrained('purchase_order_lines')->restrictOnDelete();
            $table->foreignUuid('payment_transaction_id')->nullable()->constrained('payment_transactions')->restrictOnDelete();
            $table->foreignUuid('reverses_ledger_id')->nullable()->constrained('entitlement_ledger')->restrictOnDelete();
            $table->foreignUuid('actor_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('source_type', 32);
            $table->string('external_reference', 190)->nullable();
            $table->string('source_operation_key', 190)->unique();
            $table->integer('quantity_delta');
            $table->dateTime('valid_from', 6)->nullable();
            $table->dateTime('valid_until', 6)->nullable();
            $table->text('reason');
            $table->dateTime('created_at', 6);
            $table->index(['company_id', 'valid_from', 'valid_until']);
            $table->index('purchase_order_line_id');
        });

        Schema::create('activation_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('license_id')->constrained('licenses')->restrictOnDelete();
            $table->char('key_hmac', 64)->unique();
            $table->string('pepper_version', 40)->default('v1');
            $table->string('display_prefix', 8);
            $table->string('display_suffix', 8);
            $table->string('status', 24)->default('issued')->index();
            $table->dateTime('issued_at', 6);
            $table->dateTime('activated_at', 6)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['license_id', 'status']);
        });
        DB::statement("ALTER TABLE activation_keys ADD issued_license_id CHAR(36) GENERATED ALWAYS AS (CASE WHEN status = 'issued' THEN license_id ELSE NULL END) STORED");
        DB::statement('CREATE UNIQUE INDEX activation_one_issued_key_per_license ON activation_keys (issued_license_id)');

        Schema::create('activation_key_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('activation_key_id')->constrained('activation_keys')->restrictOnDelete();
            $table->string('recipient_email', 190);
            $table->string('provider_code', 48)->nullable();
            $table->string('provider_message_id', 190)->nullable();
            $table->string('delivery_status', 24)->default('queued')->index();
            $table->string('safe_failure_code', 80)->nullable();
            $table->longText('encrypted_key_payload')->nullable();
            $table->dateTime('payload_expires_at', 6)->nullable();
            $table->dateTime('queued_at', 6);
            $table->dateTime('sent_at', 6)->nullable();
            $table->dateTime('delivered_at', 6)->nullable();
            $table->dateTime('failed_at', 6)->nullable();
            $table->index(['activation_key_id', 'queued_at']);
            $table->index(['delivery_status', 'payload_expires_at'], 'key_delivery_expiry_idx');
        });

        Schema::create('platform_security_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary()->default(1);
            $table->boolean('allow_license_reassignment')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->foreignUuid('updated_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('update_reason')->nullable();
            $table->dateTime('updated_at', 6)->nullable();
        });
        DB::table('platform_security_settings')->insert(['id' => 1, 'allow_license_reassignment' => false, 'revision' => 1]);

        Schema::create('license_transfer_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('customer_companies')->restrictOnDelete();
            $table->foreignUuid('source_license_id')->constrained('licenses')->restrictOnDelete();
            $table->foreignUuid('target_license_id')->constrained('licenses')->restrictOnDelete();
            $table->foreignUuid('actor_customer_admin_membership_id')->nullable()
                ->constrained('customer_admin_memberships', 'id', 'license_transfer_actor_membership_fk')->nullOnDelete();
            $table->foreignUuid('changed_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->dateTime('carried_expiry_at', 6);
            $table->text('reason');
            $table->dateTime('transferred_at', 6);
            $table->unique(['source_license_id', 'target_license_id'], 'license_transfer_pair_unique');
        });

        Schema::create('license_signing_keys', function (Blueprint $table): void {
            $table->string('kid', 64)->primary();
            $table->binary('public_key');
            $table->string('algorithm', 16)->default('EdDSA');
            $table->string('status', 24)->index();
            $table->dateTime('not_before', 6);
            $table->dateTime('not_after', 6)->nullable();
            $table->foreignUuid('created_by_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->dateTime('created_at', 6);
            $table->dateTime('retired_at', 6)->nullable();
        });

        Schema::create('activation_rate_buckets', function (Blueprint $table): void {
            $table->char('bucket_hash', 64)->primary();
            $table->foreignUuid('instance_id')->nullable()->constrained('instances')->nullOnDelete();
            $table->unsignedInteger('failed_attempts')->default(0);
            $table->dateTime('window_started_at', 6);
            $table->dateTime('locked_until', 6)->nullable();
            $table->dateTime('expires_at', 6)->index();
        });

        Schema::create('idempotency_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->foreignUuid('customer_admin_membership_id')->nullable()->constrained('customer_admin_memberships')->restrictOnDelete();
            $table->string('operation_scope', 100);
            $table->char('idempotency_key_hash', 64);
            $table->char('request_fingerprint', 64);
            $table->string('resource_type', 80)->nullable();
            $table->uuid('resource_id')->nullable();
            $table->string('outcome_code', 80)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('expires_at', 6)->index();
            $table->unique(['admin_user_id', 'operation_scope', 'idempotency_key_hash'], 'idempotency_admin_scope_unique');
            $table->unique(['customer_admin_membership_id', 'operation_scope', 'idempotency_key_hash'], 'idempotency_tenant_scope_unique');
        });

        DB::statement("ALTER TABLE idempotency_records ADD CONSTRAINT idempotency_exactly_one_actor CHECK ((admin_user_id IS NULL) <> (customer_admin_membership_id IS NULL))");

        Schema::create('audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('actor_kind', 24);
            $table->foreignUuid('customer_company_id')->nullable()->constrained('customer_companies')->nullOnDelete();
            $table->foreignUuid('customer_admin_membership_id')->nullable()->constrained('customer_admin_memberships')->nullOnDelete();
            $table->foreignUuid('instance_id')->nullable()->constrained('instances')->nullOnDelete();
            $table->foreignUuid('license_id')->nullable()->constrained('licenses')->nullOnDelete();
            $table->foreignUuid('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignUuid('payment_transaction_id')->nullable()->constrained('payment_transactions')->nullOnDelete();
            $table->foreignUuid('entitlement_ledger_id')->nullable()->constrained('entitlement_ledger')->nullOnDelete();
            $table->foreignUuid('payment_proof_id')->nullable()->constrained('payment_proofs')->nullOnDelete();
            $table->string('signing_kid', 64)->nullable();
            $table->string('action', 100);
            $table->string('outcome', 24)->default('success');
            $table->text('reason')->nullable();
            $table->string('request_id', 80)->nullable()->index();
            $table->json('redacted_change_summary')->nullable();
            $table->dateTime('occurred_at', 6)->index();
            $table->index(['license_id', 'occurred_at']);
            $table->index(['instance_id', 'occurred_at']);
            $table->index(['actor_admin_user_id', 'occurred_at']);
        });
        DB::statement('ALTER TABLE audit_events ADD CONSTRAINT audit_signing_kid_fk FOREIGN KEY (signing_kid) REFERENCES license_signing_keys (kid) ON DELETE SET NULL');

        DB::statement("ALTER TABLE company_entitlement_balances ADD CONSTRAINT entitlement_balance_nonnegative CHECK (entitled_seats >= 0 AND allocated_seats >= 0 AND allocated_seats <= entitled_seats)");
        DB::statement('ALTER TABLE licenses ADD CONSTRAINT license_instance_company_fk FOREIGN KEY (instance_id, customer_company_id) REFERENCES instances (id, customer_company_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE seat_allocations ADD CONSTRAINT seat_license_company_fk FOREIGN KEY (license_id, company_id) REFERENCES licenses (id, customer_company_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE instances ADD CONSTRAINT instance_status_check CHECK (status IN ('active','disabled'))");
        DB::statement("ALTER TABLE customer_companies ADD CONSTRAINT company_status_check CHECK (status IN ('pending_verification','active','suspended','closed'))");
        DB::statement("ALTER TABLE customer_admin_memberships ADD CONSTRAINT membership_status_check CHECK (status IN ('active','revoked'))");
        DB::statement("ALTER TABLE licenses ADD CONSTRAINT license_status_check CHECK (status IN ('pending','active','suspended','revoked'))");
        DB::statement("ALTER TABLE license_terms ADD CONSTRAINT license_type_check CHECK (license_type IN ('trial','paid'))");
        DB::statement("ALTER TABLE seat_allocations ADD CONSTRAINT seat_allocation_status_check CHECK (status IN ('reserved','assigned','released'))");
        DB::statement('ALTER TABLE seat_allocations ADD CONSTRAINT seat_allocation_one_seat_check CHECK (quantity = 1)');
        DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT purchase_channel_check CHECK (channel IN ('bank_transfer','b2b_request','payment_gateway'))");
        DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT purchase_status_check CHECK (status IN ('draft','submitted','awaiting_payment','payment_review','approved','fulfilled','rejected','cancelled','refunded'))");
        DB::statement('ALTER TABLE purchase_order_lines ADD CONSTRAINT purchase_quantity_positive_check CHECK (seat_quantity > 0)');
        DB::statement("ALTER TABLE payment_transactions ADD CONSTRAINT payment_method_check CHECK (method IN ('bank_transfer','b2b_invoice','payment_gateway'))");
        DB::statement("ALTER TABLE payment_transactions ADD CONSTRAINT payment_status_check CHECK (status IN ('initiated','pending_verification','verified','failed','rejected','refunded','chargeback','reversed'))");
        DB::statement("ALTER TABLE activation_keys ADD CONSTRAINT activation_key_status_check CHECK (status IN ('issued','activated','revoked'))");
        DB::statement("ALTER TABLE activation_key_deliveries ADD CONSTRAINT key_delivery_status_check CHECK (delivery_status IN ('queued','sent','delivered','failed','bounced'))");
    }

    public function down(): void
    {
        foreach ([
            'audit_events', 'idempotency_records', 'activation_rate_buckets', 'license_signing_keys',
            'license_transfer_events', 'platform_security_settings', 'activation_key_deliveries',
            'activation_keys', 'entitlement_ledger', 'gateway_webhook_events', 'payment_reviews',
            'payment_proofs', 'payment_transactions', 'purchase_order_reviews', 'purchase_order_lines', 'purchase_orders',
            'seat_allocations', 'license_terms', 'licenses', 'instance_credentials', 'instances',
            'customer_admin_permissions', 'customer_admin_memberships', 'customer_admin_principals',
            'company_entitlement_balances', 'customer_companies', 'admin_role_permissions',
            'admin_user_roles', 'admin_permissions', 'admin_roles',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
