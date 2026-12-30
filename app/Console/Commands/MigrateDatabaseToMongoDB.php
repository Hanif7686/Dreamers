<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use IteratorIterator;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;
use Throwable;

#[Signature('app:migrate-database-to-mongodb')]
#[Description('Copy all records from the configured MySQL database to MongoDB and verify them.')]
class MigrateDatabaseToMongoDB extends Command
{
    /** @var array<string, string> */
    private const TABLES = [
        'absensi' => 'id_absensi',
        'cabang' => 'id_cabang',
        'cache' => 'key',
        'cache_locks' => 'key',
        'failed_jobs' => 'id',
        'job_batches' => 'id',
        'jobs' => 'id',
        'karyawan' => 'nik',
        'migrations' => 'id',
        'password_reset_tokens' => 'email',
        'pengajuan_cuti' => 'id_cuti',
        'sessions' => 'id',
        'users' => 'id',
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $source = DB::connection('mysql');
        $target = DB::connection('mongodb');
        $collections = [];
        $expectedCounts = [];

        foreach (self::TABLES as $table => $primaryKey) {
            $collection = $target->getCollection($table);

            $expectedCounts[$table] = $source->table($table)->count();
            $actualCount = $collection->countDocuments();

            if ($actualCount > 0 && $actualCount !== $expectedCounts[$table]) {
                $this->components->error("MongoDB collection [{$table}] contains {$actualCount} documents; source has {$expectedCounts[$table]}. Nothing was migrated.");

                return self::FAILURE;
            }

            $collections[$table] = $collection;
        }

        try {
            foreach (self::TABLES as $table => $primaryKey) {
                $expectedCount = $expectedCounts[$table];

                if ($collections[$table]->countDocuments() === $expectedCount) {
                    $this->components->task("Already copied {$table} ({$expectedCount} documents)", static fn (): null => null);

                    continue;
                }

                $this->components->task("Copying {$table} ({$expectedCount} documents)", function () use ($source, $table, $primaryKey, $collections): void {
                    $source->table($table)
                        ->orderBy($primaryKey)
                        ->chunk(500, function ($rows) use ($table, $primaryKey, $collections): void {
                            $documents = [];

                            foreach ($rows as $row) {
                                $document = (array) $row;
                                $document['_id'] = $document[$primaryKey];

                                if ($table === 'cache' || $table === 'cache_locks') {
                                    $document['expires_at'] = new UTCDateTime((int) $document['expiration'] * 1000);
                                }

                                if ($table === 'sessions') {
                                    $document['last_activity_unix'] = (int) $document['last_activity'];
                                    $document['last_activity'] = new UTCDateTime((int) $document['last_activity'] * 1000);
                                    $document['expires_at'] = new UTCDateTime(((int) $document['last_activity_unix'] + (int) config('session.lifetime') * 60) * 1000);
                                }

                                $documents[] = $document;
                            }

                            if ($documents !== []) {
                                $collections[$table]->insertMany($documents);
                            }
                        }, $primaryKey);
                });
            }

            foreach (self::TABLES as $table => $primaryKey) {
                $expectedCount = $source->table($table)->count();
                $actualCount = $collections[$table]->countDocuments();

                if ($expectedCount !== $actualCount) {
                    throw new \RuntimeException("Count mismatch for [{$table}]: MySQL={$expectedCount}, MongoDB={$actualCount}.");
                }

                $this->verifyRows($table, $primaryKey, $source, $collections[$table]);
                $this->line("Verified {$table}: {$actualCount} documents");
            }

            $collections['absensi']->createIndex(['nik' => 1, 'tanggal' => 1], ['unique' => true]);
            $collections['karyawan']->createIndex(['id_cabang' => 1]);
            $collections['pengajuan_cuti']->createIndex(['nik' => 1, 'tanggal_mulai' => 1, 'tanggal_selesai' => 1]);
            $collections['migrations']->createIndex(['migration' => 1], ['unique' => true]);
            $collections['users']->createIndex(['email' => 1], ['unique' => true]);
            $collections['jobs']->createIndex(['queue' => 1, 'reserved_at' => 1, 'available_at' => 1]);
            $collections['failed_jobs']->createIndex(['uuid' => 1], ['unique' => true]);
        } catch (Throwable $exception) {
            $this->components->error('Migration or verification failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('All MongoDB collections match the MySQL source. The MySQL data remains unchanged.');

        return self::SUCCESS;
    }

    private function verifyRows(string $table, string $primaryKey, Connection $source, Collection $collection): void
    {
        $sourceRows = $source->table($table)->orderBy($primaryKey)->cursor();
        $targetRows = new IteratorIterator($collection->find([], ['sort' => [$primaryKey => 1]]));
        $sourceIterator = $sourceRows->getIterator();
        $targetIterator = $targetRows;

        $sourceIterator->rewind();
        $targetIterator->rewind();

        while ($sourceIterator->valid() && $targetIterator->valid()) {
            $sourceDocument = (array) $sourceIterator->current();
            $targetDocument = (array) $targetIterator->current();

            foreach ($sourceDocument as $field => $value) {
                if ($table === 'sessions' && $field === 'last_activity') {
                    $targetValue = $targetDocument['last_activity_unix'] ?? null;
                } else {
                    $targetValue = $targetDocument[$field] ?? null;
                }

                if ($this->normalize($value) !== $this->normalize($targetValue)) {
                    throw new \RuntimeException("Data mismatch in [{$table}] at [{$primaryKey}={$sourceDocument[$primaryKey]}], field [{$field}].");
                }
            }

            $sourceIterator->next();
            $targetIterator->next();
        }

        if ($sourceIterator->valid() || $targetIterator->valid()) {
            throw new \RuntimeException("Document count mismatch while comparing [{$table}].");
        }
    }

    private function normalize(mixed $value): mixed
    {
        return $value === null ? null : (string) $value;
    }
}
