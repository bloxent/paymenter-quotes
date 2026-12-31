<?php

use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array LETTERS = [
        'bxquotes_sent' => ['Your quote {{ $what }}', "we have written a quote for you: {{ \$title }}.\n\nIt is good until {{ \$day }}. You can accept it, ask something, or say no, all on one page.", 'Look at the quote', 'Tell me when there is a quote for me'],
        'bxquotes_answer' => ['An answer about {{ $what }}', "we answered you about {{ \$title }}:\n\n{{ \$text }}", 'Open the quote', 'Tell me when somebody answers about a quote'],
        'bxquotes_soon' => ['Your quote ends soon', "the quote {{ \$what }}, {{ \$title }}, is good until {{ \$day }}. After that day the prices may be others.", 'Look at the quote', 'Remind me before a quote ends'],
        'bxquotes_leaves' => ['Your contract ends on {{ $day }}', "we have written down that you want to end {{ \$what }}.\n\nIt ends on {{ \$day }}. Until then everything goes on as before, with its bills. If you change your mind, you can take it back until then.", 'Open the contract', 'Confirm when I end a contract'],
        'bxquotes_again' => ['Your contract begins again soon', "the contract for {{ \$what }} begins again by itself for {{ \$text }}.\n\nIf you do not want that, end it until {{ \$day }}. After that it is too late for this time.", 'Open the contract', 'Tell me before a contract begins again'],
        'bxquotes_low' => ['Your credit is nearly used up', "your credit is enough for about {{ \$text }} more. {{ \$what }} is paid by the hour and stops when nothing is left.\n\nAdd credit, and it goes on without a break.", 'Add credit', 'Tell me before my credit is used up'],
        'bxquotes_empty' => ['{{ $what }} has stopped', "your credit is used up, so {{ \$what }} has stopped. Everything in it stays until {{ \$day }}.\n\nAdd credit, and it goes on by itself.", 'Add credit', 'Tell me when a service stopped because my credit is used up'],
        'bxquotes_given' => ['{{ $what }} has a new owner', "{{ \$what }} belongs to {{ \$text }} now. It is no longer in your account, and you get no more bills for it.", 'Open my services', 'Tell me when a service I gave away was taken'],
        'bxquotes_offers' => ['You are giving {{ $what }} away', "somebody signed in to your account wants to give {{ \$what }} to {{ \$text }}. We have sent a letter there.\n\nWas that not you? Take it back now, and change your password.", 'Look at it', 'Tell me when a service of mine is given away'],
    ];

    public function up(): void
    {
        // The words first: a shop with other columns stops here, before a table is made.
        foreach (self::LETTERS as $key => [$title, $text, $press, $prefer]) {
            NotificationTemplate::firstOrNew(['key' => $key])->forceFill([
                'subject' => $title, 'body' => "# $title\n\nHello {{ \$name }},\n\n$text\n\n<div class=\"action\">\n<a class=\"button button-blue\" href=\"{{ \$link }}\">\n$press\n</a>\n</div>",
                'enabled' => true, 'mail_enabled' => 'force', 'in_app_enabled' => 'force', 'in_app_title' => $title, 'in_app_body' => '{{ $what }}', 'in_app_url' => '{{ $link }}', 'edit_preference_message' => $prefer,
            ])->save();
        }
        // What is agreed for a time, and how one gets out of it.
        Schema::create('ext_bxquotes_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->json('products')->nullable();
            $table->unsignedSmallInteger('months');
            $table->unsignedSmallInteger('notice')->default(30);
            $table->string('after', 5)->default('open');
            $table->unsignedSmallInteger('again')->default(1);
            $table->decimal('less', 5, 2)->default(0);
            $table->string('how', 6)->default('offer');
            $table->text('text')->nullable();
            $table->boolean('on')->default(true);
            $table->timestamps();
        });
        Schema::create('ext_bxquotes_quotes', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            $table->string('token', 48)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('company')->nullable();
            $table->string('currency_code', 10);
            $table->string('state', 10)->default('draft')->index();
            $table->string('title', 160)->nullable();
            $table->text('text')->nullable();
            $table->text('foot')->nullable();
            $table->text('note')->nullable();
            $table->date('until')->nullable();
            $table->foreignId('rule_id')->nullable()->constrained('ext_bxquotes_rules')->nullOnDelete();
            $table->unsignedSmallInteger('pay_days')->default(14);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('told_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('said')->nullable();
            $table->longText('signed')->nullable();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->timestamps();
        });
        Schema::create('ext_bxquotes_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_id')->constrained('ext_bxquotes_quotes')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->text('text')->nullable();
            $table->json('options')->nullable();
            $table->longText('answers')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('price', 17, 2)->default(0);
            $table->decimal('setup', 17, 2)->default(0);
            $table->decimal('normal', 17, 2)->nullable();
            $table->boolean('optional')->default(false);
            $table->boolean('taken')->default(true);
            $table->unsignedBigInteger('service_id')->nullable();
        });
        Schema::create('ext_bxquotes_words', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_id')->constrained('ext_bxquotes_quotes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('team')->default(false);
            $table->text('text');
            $table->timestamps();
        });
        Schema::create('ext_bxquotes_contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_id')->nullable()->constrained('ext_bxquotes_rules')->nullOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('months');
            $table->unsignedSmallInteger('notice');
            $table->string('after', 5);
            $table->unsignedSmallInteger('again')->default(1);
            $table->decimal('less', 5, 2)->default(0);
            $table->decimal('before', 17, 2)->nullable();
            $table->text('text')->nullable();
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable()->index();
            $table->date('leave_at')->nullable()->index();
            $table->timestamp('said_at')->nullable();
            $table->timestamp('told_at')->nullable();
            $table->timestamps();
        });
        Schema::create('ext_bxquotes_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->decimal('more', 6, 2)->default(20);
            $table->boolean('cap')->default(true);
            $table->unsignedSmallInteger('least')->default(24);
            $table->unsignedTinyInteger('idle')->default(30);
            $table->unsignedSmallInteger('keep')->default(7);
            $table->unsignedSmallInteger('most')->default(0);
            $table->boolean('on')->default(true);
            $table->timestamps();
        });
        Schema::create('ext_bxquotes_meters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rate_id')->nullable()->constrained('ext_bxquotes_rates')->nullOnDelete();
            $table->string('state', 6)->default('runs')->index();
            $table->decimal('month', 17, 2);
            $table->decimal('hour', 17, 6);
            $table->boolean('cap');
            $table->unsignedTinyInteger('idle');
            $table->unsignedSmallInteger('keep');
            $table->dateTime('at');
            $table->timestamp('told_at')->nullable();
            $table->timestamp('empty_at')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->timestamps();
        });
        Schema::create('ext_bxquotes_usage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meter_id')->constrained('ext_bxquotes_meters')->cascadeOnDelete();
            $table->char('month', 7);
            $table->unsignedInteger('on')->default(0);
            $table->unsignedInteger('off')->default(0);
            $table->decimal('sum', 19, 6)->default(0);
            $table->decimal('taken', 17, 2)->default(0);
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unique(['meter_id', 'month']);
        });
        Schema::create('ext_bxquotes_hands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email')->nullable();
            $table->string('token', 64)->nullable()->unique();
            $table->string('state', 5)->default('open')->index();
            $table->boolean('team')->default(false);
            $table->timestamp('dies_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['hands', 'usage', 'meters', 'rates', 'contracts', 'words', 'lines', 'quotes', 'rules'] as $one) {
            Schema::dropIfExists("ext_bxquotes_$one");
        }
        NotificationTemplate::whereIn('key', array_keys(self::LETTERS))->delete();
    }
};
