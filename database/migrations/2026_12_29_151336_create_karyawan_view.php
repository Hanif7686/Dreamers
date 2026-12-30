<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDefaultConnection() !== 'mongodb') {
            return;
        }

        DB::connection('mongodb')->getDatabase()->command([
            'create' => 'karyawan_view',
            'viewOn' => 'karyawan',
            'pipeline' => [
                [
                    '$lookup' => [
                        'from' => 'cabang',
                        'localField' => 'id_cabang',
                        'foreignField' => 'id_cabang',
                        'as' => 'cabang',
                    ],
                ],
                [
                    '$unwind' => [
                        'path' => '$cabang',
                        'preserveNullAndEmptyArrays' => true,
                    ],
                ],
                [
                    '$project' => [
                        '_id' => 0,
                        'nik' => 1,
                        'nama_lengkap' => 1,
                        'no_hp' => 1,
                        'alamat' => 1,
                        'jabatan' => 1,
                        'gaji_pokok' => 1,
                        'sisa_kuota_cuti' => 1,
                        'is_active' => 1,
                        'cabang' => [
                            'id_cabang' => '$cabang.id_cabang',
                            'nama_cabang' => '$cabang.nama_cabang',
                            'alamat_cabang' => '$cabang.alamat_cabang',
                            'status_operasional' => '$cabang.status_operasional',
                        ],
                    ],
                ],
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDefaultConnection() !== 'mongodb') {
            return;
        }

        DB::connection('mongodb')->getDatabase()->command([
            'drop' => 'karyawan_view',
        ]);
    }
};
