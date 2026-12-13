<?php
/*
 * Salin file ini menjadi config.local.php lalu isi dari Supabase:
 * Dashboard project -> tombol "Connect" -> pilih "Session pooler".
 * Contoh connection string:
 *   postgresql://postgres.abcdefghijklmn:[YOUR-PASSWORD]@aws-1-ap-southeast-1.pooler.supabase.com:5432/postgres
 *                └──────── db_user ───────┘                └──────────── db_host ───────────┘  └port┘ └db_name┘
 * config.local.php tidak ikut ter-push ke GitHub (.gitignore).
 */
return [
    'db_host' => 'aws-1-ap-southeast-1.pooler.supabase.com',
    'db_port' => '5432',
    'db_name' => 'postgres',
    'db_user' => 'postgres.PROJECT-REF-KAMU',
    'db_pass' => 'PASSWORD-DATABASE-KAMU',
    'db_sslmode' => 'require',
];
