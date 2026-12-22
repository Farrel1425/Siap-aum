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

Alur koneksi: browser HTTPS port 443 → reverse proxy pada host yang sama → HTTP 127.0.0.1:8080 → Nginx container port 80 → PHP-FPM.

Di `.env` server produksi, gunakan satu entri untuk setiap variabel:

```dotenv
APP_URL=https://siapaum.tabanankab.go.id
APP_FORCE_HTTPS=false
SESSION_SECURE_COOKIE=true
APP_BIND_IP=127.0.0.1
APP_PORT=8080
```

`compose.production.yaml` memakai pemetaan `127.0.0.1:8080:80` sebagai bawaan. Nilai di `.env` mengesampingkan bawaan tersebut. Sertifikat HTTPS dikelola oleh reverse proxy host; container tidak membutuhkan sertifikat.

Alamat loopback ini cocok jika reverse proxy berjalan langsung di host yang sama. Jika proxy berada di server lain, gunakan IP privat server aplikasi. Jika proxy berada di container lain, gunakan jaringan Docker yang sesuai; `127.0.0.1` di dalam container menunjuk container itu sendiri.

Periksa pemakaian port 8080. Jika sudah dipakai container SIAP AUM yang lama, container tersebut akan diperbarui oleh Compose:

```bash
sudo ss -tlnp | grep ':8080 '
```

Setelah perubahan kode tersedia dan `.env` disimpan, build image sebelum memperbarui container:

```bash
cd /var/www/siap-aum
sudo docker compose -f compose.production.yaml build app nginx
sudo docker compose -f compose.production.yaml up -d
sudo docker compose -f compose.production.yaml exec -u www-data app php artisan config:cache
curl --max-time 10 -I http://127.0.0.1:8080/
```

Untuk rilis yang menambah migrasi, jalankan `sudo docker compose -f compose.production.yaml exec -u www-data app php artisan migrate --force` setelah backup database. Jangan menjalankan `migrate:fresh` pada database produksi.

Pada Nginx reverse proxy host, gunakan `proxy_pass http://127.0.0.1:8080;` di dalam blok HTTPS domain, serta teruskan header `Host`, `X-Forwarded-For`, dan `X-Forwarded-Proto` (bernilai `https` untuk permintaan HTTPS). Laravel harus memercayai reverse proxy agar URL dan redirect menggunakan HTTPS. Sertifikat dan port publik 443 tetap berada di reverse proxy host.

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
