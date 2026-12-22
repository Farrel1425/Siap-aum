apt-get install libreoffice --no-install-recommends
sudo apt-get install libreoffice-java-common default-jre
export HOME=/tmp

## Menjalankan dengan Docker

Prasyarat: Docker Desktop dengan Docker Compose.

```bash
docker compose up -d --build
docker compose exec app php artisan migrate --seed
```

Akses layanan:

- Aplikasi: http://localhost:8080
- Vite: http://localhost:5173
- Mailpit: http://localhost:8025
- MySQL dari host: `127.0.0.1:3308`

Perintah Laravel dijalankan melalui container aplikasi, misalnya:

```bash
docker compose exec app php artisan test
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
```

Untuk menghentikan container tanpa menghapus database:

```bash
docker compose down
```

Gunakan `docker compose down -v` hanya jika ingin sekaligus menghapus seluruh data MySQL Docker.

## Docker Produksi di Belakang Reverse Proxy

Alur koneksi: browser HTTPS port 443 → reverse proxy admin → HTTPS server aplikasi port 443 → Nginx container port 443 → PHP-FPM.

Di `.env` server produksi, gunakan satu entri untuk setiap variabel:

```dotenv
APP_URL=https://siapaum.tabanankab.go.id
APP_FORCE_HTTPS=true
SESSION_SECURE_COOKIE=true
APP_BIND_IP=10.80.1.147
APP_PORT=443
TLS_CERTIFICATE_PATH=/etc/siap-aum/tls/fullchain.pem
TLS_PRIVATE_KEY_PATH=/etc/siap-aum/tls/privkey.pem
```

`compose.production.yaml` memakai port 443 sebagai bawaan. Nilai `APP_PORT` yang sudah ada di `.env` mengesampingkan bawaan tersebut. Docker lokal tetap memakai port 8080.

Sediakan sertifikat dengan rantai lengkap untuk `siapaum.tabanankab.go.id` dan private key yang cocok pada dua path di atas. Minta sertifikat dari admin pengelola domain/PKI. Simpan keduanya di luar repository; key hanya boleh dibaca oleh administrator dan Nginx. Compose memasangnya hanya-baca.

Sebelum mengganti port, periksa bahwa port 443 pada IP privat belum dipakai:

```bash
sudo ss -tlnp | grep ':443 '
```

Setelah perubahan kode tersedia, sertifikat dipasang, dan `.env` disimpan, build dan terapkan Nginx HTTPS:

```bash
cd /var/www/siap-aum
sudo docker compose -f compose.production.yaml build nginx
sudo docker compose -f compose.production.yaml up -d --no-deps nginx
sudo docker compose -f compose.production.yaml up -d --no-deps app
sudo docker compose -f compose.production.yaml exec -u www-data app php artisan config:cache
curl --max-time 10 --resolve siapaum.tabanankab.go.id:443:10.80.1.147 -I https://siapaum.tabanankab.go.id/
```

Untuk sertifikat dari CA internal, tambahkan `--cacert /path/ca.pem` pada perintah curl. Untuk menerapkan perubahan kode aplikasi dalam image app, jalankan build/deploy aplikasi juga.

Pada server reverse proxy, admin perlu mengatur upstream domain ke `https://10.80.1.147:443`, serta meneruskan header `Host`, `X-Forwarded-For`, dan `X-Forwarded-Proto`. Untuk sertifikat domain, gunakan SNI `siapaum.tabanankab.go.id` dan CA yang sesuai saat memverifikasi TLS backend. Di Nginx reverse proxy, gunakan `proxy_ssl_server_name on`, `proxy_ssl_name siapaum.tabanankab.go.id`, `proxy_ssl_verify on`, dan `proxy_ssl_trusted_certificate` ke bundle CA yang dipercaya. Jangan kirim HTTP biasa ke listener HTTPS ini.

Jika backend memberi respons 200 tetapi domain tetap 502, jalankan `curl` ke upstream yang sama dari server reverse proxy, lalu periksa konfigurasi upstream, rute jaringan, firewall, dan log error reverse proxy.

## Sebelum Sinkronisasi, Jalankan Query Berikut

```sql
DELETE
FROM
	kelengkapan_permohonan
WHERE
	kelengkapan_permohonan.id_permohonan IN (
	SELECT
		*
	FROM
		(
		SELECT DISTINCT
			( b.id_permohonan )
		FROM
			permohonan a
			RIGHT JOIN kelengkapan_permohonan b ON a.id = b.id_permohonan
		WHERE
			a.id IS NULL UNION
		SELECT DISTINCT
			( b.id_permohonan )
		FROM
			permohonan a
			RIGHT JOIN detail_permohonan b ON a.id = b.id_permohonan
		WHERE
			a.id IS NULL
		) AS c
	);
```

```sql
DELETE
FROM
	detail_permohonan
WHERE
	detail_permohonan.id_permohonan IN (
	SELECT
		*
	FROM
		(
		SELECT DISTINCT
			( b.id_permohonan )
		FROM
			permohonan a
			RIGHT JOIN kelengkapan_permohonan b ON a.id = b.id_permohonan
		WHERE
			a.id IS NULL UNION
		SELECT DISTINCT
			( b.id_permohonan )
		FROM
			permohonan a
			RIGHT JOIN detail_permohonan b ON a.id = b.id_permohonan
		WHERE
			a.id IS NULL
		) AS c
	);
```

```sql
DELETE
FROM
	alur_permohonan
WHERE
	id_user = 16
```

```sql
DELETE
FROM
	alur_permohonan
WHERE
	alur_permohonan.id_permohonan IN (
	SELECT
		*
	FROM
		(
		SELECT DISTINCT
			( b.id_permohonan )
		FROM
			permohonan a
			RIGHT JOIN alur_permohonan b ON a.id = b.id_permohonan
		WHERE
			a.id IS NULL
		) AS c
	);
```

```sql
DELETE
FROM
	kuisioner
WHERE
	kuisioner.id_permohonan IN (
	SELECT
		*
	FROM
		(
		SELECT DISTINCT
			( b.id_permohonan )
		FROM
			permohonan a
			RIGHT JOIN kuisioner b ON a.id = b.id_permohonan
		WHERE
			a.id IS NULL
		) AS c
	);
```

```sql
DELETE
FROM
	alur_permohonan
WHERE
	alur_permohonan.id_permohonan IN (
	SELECT
		*
	FROM
		(
		SELECT DISTINCT
			( b.id_permohonan )
		FROM
			permohonan a
			RIGHT JOIN alur_permohonan b ON a.id = b.id_permohonan
		WHERE
			a.id IS NULL
			or a.`status` = 'Tidak Aktif'
		) AS c
	);
```

```sql
DELETE
FROM
	kelengkapan_permohonan
WHERE
	kelengkapan_permohonan.id_permohonan IN (
	SELECT
		*
	FROM
		(
		SELECT DISTINCT
			( b.id_permohonan )
		FROM
			permohonan a
			RIGHT JOIN kelengkapan_permohonan b ON a.id = b.id_permohonan
		WHERE
			a.id IS NULL
			or a.`status` = 'Tidak Aktif'
		) AS c
	);
```

```sql

DELETE
FROM
	reklame_pembayaran
WHERE
	reklame_pembayaran.id_permohonan IN (
	SELECT
		*
	FROM
		(
		SELECT DISTINCT
			( b.id_permohonan )
		FROM
			permohonan a
			RIGHT JOIN reklame_pembayaran b ON a.id = b.id_permohonan
		WHERE
			a.id IS NULL
		) AS c
	);
```

```sql

UPDATE kuesioners
SET pendidikan = 'SMA/SMK'
WHERE
	pendidikan = 'SMA';
UPDATE kuesioners
SET pendidikan = 'DIPLOMA'
WHERE
	pendidikan = 'DIPL';
```

$permohonan = Permohonan::with('pembayaranReklame')->where('jenis_izin_id', 9)->get();
foreach ($permohonan as $permohonans) {
    $no_skpd = $permohonans->pembayaranReklame->nomor_skpd;
    $permohonans->kelengkapanPermohonan()->create([
        'label' => 'Nomor SKPD',
        'tipe' => 'text',
        'kode_isian' => 'NO_SKPD',
        'value' => $no_skpd,
    ]);
}

php artisan generate:ulid-jenis-izin

php artisan kuesioner:normalization
