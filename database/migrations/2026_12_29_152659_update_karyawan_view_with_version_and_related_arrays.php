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
            'collMod' => 'karyawan_view',
            'viewOn' => 'karyawan',
            'pipeline' => $this->viewPipeline(true),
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
            'collMod' => 'karyawan_view',
            'viewOn' => 'karyawan',
            'pipeline' => $this->viewPipeline(false),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function viewPipeline(bool $withVersionAndArrays): array
    {
        $pipeline = [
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
        ];

        if ($withVersionAndArrays) {
            $pipeline[] = [
                '$lookup' => [
                    'from' => 'absensi',
                    'localField' => 'nik',
                    'foreignField' => 'nik',
                    'pipeline' => [
                        ['$sort' => ['tanggal' => 1, 'id_absensi' => 1]],
                        [
                            '$project' => [
                                '_id' => 0,
                                'id_absensi' => 1,
                                'tanggal' => 1,
                                'jam_masuk' => 1,
                                'jam_pulang' => 1,
                                'status_kehadiran' => 1,
                                'keterangan_susulan' => 1,
                            ],
                        ],
                    ],
                    'as' => 'absensi',
                ],
            ];

            $pipeline[] = [
                '$lookup' => [
                    'from' => 'pengajuan_cuti',
                    'localField' => 'nik',
                    'foreignField' => 'nik',
                    'pipeline' => [
                        ['$sort' => ['tanggal_mulai' => 1, 'id_cuti' => 1]],
                        [
                            '$project' => [
                                '_id' => 0,
                                'id_cuti' => 1,
                                'tanggal_mulai' => 1,
                                'tanggal_selesai' => 1,
                                'alasan' => 1,
                                'status_pengajuan' => 1,
                                'disetujui_oleh' => 1,
                            ],
                        ],
                    ],
                    'as' => 'pengajuan_cuti',
                ],
            ];

            $pipeline[] = [
                '$setWindowFields' => [
                    'sortBy' => ['nik' => 1],
                    'output' => [
                        'version' => ['$documentNumber' => new stdClass],
                    ],
                ],
            ];
        }

        $projection = [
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
        ];

        if ($withVersionAndArrays) {
            $projection['version'] = 1;
            $projection['absensi'] = 1;
            $projection['pengajuan_cuti'] = 1;
        }

        $pipeline[] = ['$project' => $projection];

        if ($withVersionAndArrays) {
            $pipeline[] = ['$sort' => ['nik' => 1]];
        }

        return $pipeline;
    }
};
