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
        if (DB::getDefaultConnection() !== 'mysql') {
            return;
        }

        DB::connection('mysql')->statement(<<<'SQL'
            CREATE OR REPLACE VIEW karyawan_view AS
            SELECT
                ROW_NUMBER() OVER (ORDER BY k.nik) AS version,
                k.nik,
                k.nama_lengkap,
                k.no_hp,
                k.alamat,
                k.jabatan,
                k.gaji_pokok,
                k.sisa_kuota_cuti,
                k.is_active,
                JSON_OBJECT(
                    'id_cabang', c.id_cabang,
                    'nama_cabang', c.nama_cabang,
                    'alamat_cabang', c.alamat_cabang,
                    'status_operasional', c.status_operasional
                ) AS cabang,
                COALESCE((
                    SELECT JSON_ARRAYAGG(JSON_OBJECT(
                        'id_absensi', a.id_absensi,
                        'tanggal', a.tanggal,
                        'jam_masuk', a.jam_masuk,
                        'jam_pulang', a.jam_pulang,
                        'status_kehadiran', a.status_kehadiran,
                        'keterangan_susulan', a.keterangan_susulan
                    ))
                    FROM absensi AS a
                    WHERE a.nik = k.nik
                ), JSON_ARRAY()) AS absensi,
                COALESCE((
                    SELECT JSON_ARRAYAGG(JSON_OBJECT(
                        'id_cuti', p.id_cuti,
                        'tanggal_mulai', p.tanggal_mulai,
                        'tanggal_selesai', p.tanggal_selesai,
                        'alasan', p.alasan,
                        'status_pengajuan', p.status_pengajuan,
                        'disetujui_oleh', p.disetujui_oleh
                    ))
                    FROM pengajuan_cuti AS p
                    WHERE p.nik = k.nik
                ), JSON_ARRAY()) AS pengajuan_cuti
            FROM karyawan AS k
            LEFT JOIN cabang AS c ON c.id_cabang = k.id_cabang
            ORDER BY k.nik
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDefaultConnection() !== 'mysql') {
            return;
        }

        DB::connection('mysql')->statement('DROP VIEW IF EXISTS karyawan_view');
    }
};
