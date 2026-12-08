<?php
// =====================================================================
// MBG CONTROL CENTER - SINGLE FILE PHP + MYSQLI (XAMPP READY)
// Database: db_mbg_kelompok2
// =====================================================================
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function get_db() {
    $conn = new mysqli("127.0.0.1:Kelompok 2", "root", "", "db_mbg_kelompok2", 3306);
    $conn->set_charset("utf8mb4");
    return $conn;
}

if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    $api = trim($_GET['api'], '/');
    $method = $_SERVER['REQUEST_METHOD'];
    $raw = file_get_contents('php://input');
    $data = $raw ? json_decode($raw, true) : [];

    try {
        $conn = get_db();

        if ($api === 'health') {
            $row = $conn->query("SELECT DATABASE() AS db, COUNT(*) AS jml_siswa FROM siswa")->fetch_assoc();
            echo json_encode(['ok' => true, 'info' => $row]);
            exit;
        }

        if ($api === 'dashboard') {
            $stats = [
                'dapur'        => (int)$conn->query("SELECT COUNT(*) c FROM dapur_sppg")->fetch_assoc()['c'],
                'sekolah'      => (int)$conn->query("SELECT COUNT(*) c FROM sekolah")->fetch_assoc()['c'],
                'siswa'        => (int)$conn->query("SELECT COUNT(*) c FROM siswa")->fetch_assoc()['c'],
                'siswa_alergi' => (int)$conn->query("SELECT COUNT(*) c FROM siswa WHERE riwayat_alergi IS NOT NULL")->fetch_assoc()['c'],
                'bahan'        => (int)$conn->query("SELECT COUNT(*) c FROM bahan_baku")->fetch_assoc()['c'],
                'menu'         => (int)$conn->query("SELECT COUNT(*) c FROM paket_menu")->fetch_assoc()['c'],
                'pengiriman'   => (int)$conn->query("SELECT COUNT(*) c FROM pengiriman_harian")->fetch_assoc()['c'],
                'total_porsi'  => (int)$conn->query("SELECT COALESCE(SUM(jumlah_porsi_kirim),0) c FROM pengiriman_harian")->fetch_assoc()['c'],
            ];
            $lookups = [
                'dapur_list'   => $conn->query("SELECT id, kode_dapur, nama_dapur, wilayah_kecamatan FROM dapur_sppg ORDER BY id")->fetch_all(MYSQLI_ASSOC),
                'sekolah_list' => $conn->query("SELECT id, npsn, nama_sekolah, jenjang, dapur_id FROM sekolah ORDER BY id")->fetch_all(MYSQLI_ASSOC),
                'menu_list'    => $conn->query("SELECT id, kode_menu, nama_menu, kalori_total FROM paket_menu ORDER BY id")->fetch_all(MYSQLI_ASSOC),
                'bahan_list'   => $conn->query("SELECT id, kode_bahan, nama_bahan, satuan FROM bahan_baku ORDER BY id")->fetch_all(MYSQLI_ASSOC),
            ];
            $recent = $conn->query("SELECT p.*, d.nama_dapur, s.nama_sekolah, m.nama_menu FROM pengiriman_harian p JOIN dapur_sppg d ON d.id=p.dapur_id JOIN sekolah s ON s.id=p.sekolah_id JOIN paket_menu m ON m.id=p.menu_id ORDER BY p.tanggal_kirim DESC, p.id DESC LIMIT 8")->fetch_all(MYSQLI_ASSOC);
            $allergy = $conn->query("SELECT riwayat_alergi AS jenis, COUNT(*) AS jumlah FROM siswa WHERE riwayat_alergi IS NOT NULL GROUP BY riwayat_alergi ORDER BY jumlah DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);
            $dapur_load = $conn->query("SELECT d.nama_dapur, d.kapasitas_porsi_harian, COUNT(sw.id) AS total_siswa FROM dapur_sppg d LEFT JOIN sekolah s ON s.dapur_id=d.id LEFT JOIN siswa sw ON sw.sekolah_id=s.id GROUP BY d.id, d.nama_dapur, d.kapasitas_porsi_harian ORDER BY d.id LIMIT 5")->fetch_all(MYSQLI_ASSOC);
            echo json_encode(['stats'=>$stats,'lookups'=>$lookups,'recent_shipments'=>$recent,'allergy_stats'=>$allergy,'dapur_load'=>$dapur_load]);
            exit;
        }

        // DAPUR
        if ($api === 'dapur') {
            if ($method === 'GET') {
                echo json_encode($conn->query("SELECT d.*, COUNT(DISTINCT s.id) AS jumlah_sekolah FROM dapur_sppg d LEFT JOIN sekolah s ON s.dapur_id=d.id GROUP BY d.id ORDER BY d.id")->fetch_all(MYSQLI_ASSOC));
                exit;
            }
            $st = $conn->prepare("INSERT INTO dapur_sppg (kode_dapur,nama_dapur,penanggung_jawab,alamat,wilayah_kecamatan,kontak_telepon,kapasitas_porsi_harian,status_aktif) VALUES (?,?,?,?,?,?,?,?)");
            $kap = (int)$data['kapasitas_porsi_harian']; $sa = $data['status_aktif'] ?? 'Aktif';
            $st->bind_param("ssssssis", $data['kode_dapur'],$data['nama_dapur'],$data['penanggung_jawab'],$data['alamat'],$data['wilayah_kecamatan'],$data['kontak_telepon'],$kap,$sa);
            $st->execute();
            echo json_encode(['ok'=>true,'id'=>$conn->insert_id]); exit;
        }
        if (preg_match('#^dapur/(\d+)$#', $api, $m)) {
            $id = (int)$m[1];
            if ($method === 'PUT') {
                $st = $conn->prepare("UPDATE dapur_sppg SET kode_dapur=?,nama_dapur=?,penanggung_jawab=?,alamat=?,wilayah_kecamatan=?,kontak_telepon=?,kapasitas_porsi_harian=?,status_aktif=? WHERE id=?");
                $kap = (int)$data['kapasitas_porsi_harian'];
                $st->bind_param("ssssssisi", $data['kode_dapur'],$data['nama_dapur'],$data['penanggung_jawab'],$data['alamat'],$data['wilayah_kecamatan'],$data['kontak_telepon'],$kap,$data['status_aktif'],$id);
                $st->execute(); echo json_encode(['ok'=>true]); exit;
            }
            $st = $conn->prepare("DELETE FROM dapur_sppg WHERE id=?"); $st->bind_param("i",$id); $st->execute();
            echo json_encode(['ok'=>true]); exit;
        }

        // SEKOLAH
        if ($api === 'sekolah') {
            if ($method === 'GET') {
                echo json_encode($conn->query("SELECT s.*, d.nama_dapur, COUNT(sw.id) AS jumlah_siswa FROM sekolah s JOIN dapur_sppg d ON d.id=s.dapur_id LEFT JOIN siswa sw ON sw.sekolah_id=s.id GROUP BY s.id ORDER BY s.id")->fetch_all(MYSQLI_ASSOC));
                exit;
            }
            $st = $conn->prepare("INSERT INTO sekolah (npsn,nama_sekolah,jenjang,alamat,kecamatan,nama_kepsek,kontak_sekolah,dapur_id) VALUES (?,?,?,?,?,?,?,?)");
            $did = (int)$data['dapur_id'];
            $st->bind_param("sssssssi", $data['npsn'],$data['nama_sekolah'],$data['jenjang'],$data['alamat'],$data['kecamatan'],$data['nama_kepsek'],$data['kontak_sekolah'],$did);
            $st->execute(); echo json_encode(['ok'=>true,'id'=>$conn->insert_id]); exit;
        }
        if (preg_match('#^sekolah/(\d+)$#', $api, $m)) {
            $id = (int)$m[1];
            if ($method === 'PUT') {
                $st = $conn->prepare("UPDATE sekolah SET npsn=?,nama_sekolah=?,jenjang=?,alamat=?,kecamatan=?,nama_kepsek=?,kontak_sekolah=?,dapur_id=? WHERE id=?");
                $did = (int)$data['dapur_id'];
                $st->bind_param("sssssssii", $data['npsn'],$data['nama_sekolah'],$data['jenjang'],$data['alamat'],$data['kecamatan'],$data['nama_kepsek'],$data['kontak_sekolah'],$did,$id);
                $st->execute(); echo json_encode(['ok'=>true]); exit;
            }
            $st = $conn->prepare("DELETE FROM sekolah WHERE id=?"); $st->bind_param("i",$id); $st->execute();
            echo json_encode(['ok'=>true]); exit;
        }

        // SISWA
        if ($api === 'siswa') {
            if ($method === 'GET') {
                $q = trim($_GET['q'] ?? '');
                $sk = trim($_GET['sekolah_id'] ?? '');
                $al = ($_GET['alergi_only'] ?? '') === '1';
                $page = max(1, (int)($_GET['page'] ?? 1));
                $limit = min(100, max(10, (int)($_GET['limit'] ?? 25)));
                $offset = ($page - 1) * $limit;

                $where = ["1=1"]; $types = ""; $params = [];
                if ($q !== '') {
                    $where[] = "(sw.nama_siswa LIKE ? OR sw.nisn LIKE ? OR sw.riwayat_alergi LIKE ?)";
                    $like = "%$q%"; $types .= "sss"; array_push($params, $like, $like, $like);
                }
                if ($sk !== '') {
                    $where[] = "sw.sekolah_id = ?"; $types .= "i"; $params[] = (int)$sk;
                }
                if ($al) $where[] = "sw.riwayat_alergi IS NOT NULL";
                $wsql = implode(" AND ", $where);

                $stc = $conn->prepare("SELECT COUNT(*) c FROM siswa sw WHERE $wsql");
                if ($types) $stc->bind_param($types, ...$params);
                $stc->execute();
                $total = (int)$stc->get_result()->fetch_assoc()['c'];

                $st = $conn->prepare("SELECT sw.*, sk.nama_sekolah, sk.jenjang FROM siswa sw JOIN sekolah sk ON sk.id=sw.sekolah_id WHERE $wsql ORDER BY sw.id DESC LIMIT ? OFFSET ?");
                $types2 = $types . "ii"; $params2 = array_merge($params, [$limit, $offset]);
                $st->bind_param($types2, ...$params2);
                $st->execute();
                $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
                echo json_encode(['rows'=>$rows,'total'=>$total,'page'=>$page,'limit'=>$limit]);
                exit;
            }
            $st = $conn->prepare("INSERT INTO siswa (nisn,nama_siswa,jenis_kelamin,kelas,sekolah_id,riwayat_alergi,status_penerima) VALUES (?,?,?,?,?,?,?)");
            $sid = (int)$data['sekolah_id']; $al = !empty($data['riwayat_alergi']) ? $data['riwayat_alergi'] : null; $sp = $data['status_penerima'] ?? 'Aktif';
            $st->bind_param("ssssiss", $data['nisn'],$data['nama_siswa'],$data['jenis_kelamin'],$data['kelas'],$sid,$al,$sp);
            $st->execute(); echo json_encode(['ok'=>true,'id'=>$conn->insert_id]); exit;
        }
        if (preg_match('#^siswa/(\d+)$#', $api, $m)) {
            $id = (int)$m[1];
            if ($method === 'PUT') {
                $st = $conn->prepare("UPDATE siswa SET nisn=?,nama_siswa=?,jenis_kelamin=?,kelas=?,sekolah_id=?,riwayat_alergi=?,status_penerima=? WHERE id=?");
                $sid = (int)$data['sekolah_id']; $al = !empty($data['riwayat_alergi']) ? $data['riwayat_alergi'] : null;
                $st->bind_param("ssssissi", $data['nisn'],$data['nama_siswa'],$data['jenis_kelamin'],$data['kelas'],$sid,$al,$data['status_penerima'],$id);
                $st->execute(); echo json_encode(['ok'=>true]); exit;
            }
            $st = $conn->prepare("DELETE FROM siswa WHERE id=?"); $st->bind_param("i",$id); $st->execute();
            echo json_encode(['ok'=>true]); exit;
        }

        // BAHAN
        if ($api === 'bahan') {
            if ($method === 'GET') {
                echo json_encode($conn->query("SELECT * FROM bahan_baku ORDER BY id")->fetch_all(MYSQLI_ASSOC)); exit;
            }
            $st = $conn->prepare("INSERT INTO bahan_baku (kode_bahan,nama_bahan,kategori,satuan,stok_gudang,harga_satuan) VALUES (?,?,?,?,?,?)");
            $sg = (float)$data['stok_gudang']; $hs = (float)$data['harga_satuan'];
            $st->bind_param("ssssdd", $data['kode_bahan'],$data['nama_bahan'],$data['kategori'],$data['satuan'],$sg,$hs);
            $st->execute(); echo json_encode(['ok'=>true,'id'=>$conn->insert_id]); exit;
        }
        if (preg_match('#^bahan/(\d+)$#', $api, $m)) {
            $id = (int)$m[1];
            if ($method === 'PUT') {
                $st = $conn->prepare("UPDATE bahan_baku SET kode_bahan=?,nama_bahan=?,kategori=?,satuan=?,stok_gudang=?,harga_satuan=? WHERE id=?");
                $sg = (float)$data['stok_gudang']; $hs = (float)$data['harga_satuan'];
                $st->bind_param("ssssddi", $data['kode_bahan'],$data['nama_bahan'],$data['kategori'],$data['satuan'],$sg,$hs,$id);
                $st->execute(); echo json_encode(['ok'=>true]); exit;
            }
            $st = $conn->prepare("DELETE FROM bahan_baku WHERE id=?"); $st->bind_param("i",$id); $st->execute();
            echo json_encode(['ok'=>true]); exit;
        }

        // MENU & RESEP M:N
        if ($api === 'menu') {
            if ($method === 'GET') {
                echo json_encode($conn->query("SELECT * FROM paket_menu ORDER BY id")->fetch_all(MYSQLI_ASSOC)); exit;
            }
            $st = $conn->prepare("INSERT INTO paket_menu (kode_menu,nama_menu,deskripsi_komposisi,kalori_total,target_jenjang,biaya_porsi) VALUES (?,?,?,?,?,?)");
            $dk = $data['deskripsi_komposisi'] ?? ''; $kt = (int)$data['kalori_total']; $bp = (float)$data['biaya_porsi'];
            $st->bind_param("sssiss", $data['kode_menu'],$data['nama_menu'],$dk,$kt,$data['target_jenjang'],$bp);
            $st->execute(); echo json_encode(['ok'=>true,'id'=>$conn->insert_id]); exit;
        }
        if (preg_match('#^menu/(\d+)$#', $api, $m)) {
            $id = (int)$m[1];
            if ($method === 'PUT') {
                $st = $conn->prepare("UPDATE paket_menu SET kode_menu=?,nama_menu=?,deskripsi_komposisi=?,kalori_total=?,target_jenjang=?,biaya_porsi=? WHERE id=?");
                $dk = $data['deskripsi_komposisi'] ?? ''; $kt = (int)$data['kalori_total']; $bp = (float)$data['biaya_porsi'];
                $st->bind_param("sssisdi", $data['kode_menu'],$data['nama_menu'],$dk,$kt,$data['target_jenjang'],$bp,$id);
                $st->execute(); echo json_encode(['ok'=>true]); exit;
            }
            $st = $conn->prepare("DELETE FROM paket_menu WHERE id=?"); $st->bind_param("i",$id); $st->execute();
            echo json_encode(['ok'=>true]); exit;
        }
        if (preg_match('#^menu/(\d+)/bahan$#', $api, $m)) {
            $mid = (int)$m[1];
            if ($method === 'GET') {
                $st = $conn->prepare("SELECT dmb.*, b.kode_bahan, b.nama_bahan, b.kategori, b.satuan FROM detail_menu_bahan dmb JOIN bahan_baku b ON b.id=dmb.bahan_id WHERE dmb.menu_id=? ORDER BY dmb.id");
                $st->bind_param("i", $mid); $st->execute();
                echo json_encode($st->get_result()->fetch_all(MYSQLI_ASSOC)); exit;
            }
            $st = $conn->prepare("INSERT INTO detail_menu_bahan (menu_id,bahan_id,takaran_per_porsi,keterangan) VALUES (?,?,?,?)");
            $bid = (int)$data['bahan_id']; $tk = (float)$data['takaran_per_porsi']; $ket = !empty($data['keterangan']) ? $data['keterangan'] : null;
            $st->bind_param("iids", $mid,$bid,$tk,$ket); $st->execute();
            echo json_encode(['ok'=>true,'id'=>$conn->insert_id]); exit;
        }
        if (preg_match('#^menu/bahan/(\d+)$#', $api, $m)) {
            $id = (int)$m[1];
            $st = $conn->prepare("DELETE FROM detail_menu_bahan WHERE id=?"); $st->bind_param("i",$id); $st->execute();
            echo json_encode(['ok'=>true]); exit;
        }

        // PENGIRIMAN & BELUM KIRIM
        if ($api === 'pengiriman/belum') {
            $tgl = $_GET['tanggal'] ?? '2026-11-28';
            $st = $conn->prepare("SELECT s.id AS sekolah_id, s.npsn, s.nama_sekolah, s.jenjang, s.kecamatan, s.dapur_id, d.nama_dapur, COUNT(sw.id) AS jml_siswa FROM sekolah s JOIN dapur_sppg d ON d.id=s.dapur_id LEFT JOIN siswa sw ON sw.sekolah_id=s.id AND sw.status_penerima='Aktif' LEFT JOIN pengiriman_harian p ON p.sekolah_id=s.id AND p.tanggal_kirim=? AND p.status_pengiriman!='Dibatalkan' WHERE p.id IS NULL GROUP BY s.id,s.npsn,s.nama_sekolah,s.jenjang,s.kecamatan,s.dapur_id,d.nama_dapur ORDER BY s.id");
            $st->bind_param("s", $tgl); $st->execute();
            echo json_encode($st->get_result()->fetch_all(MYSQLI_ASSOC)); exit;
        }
        if ($api === 'pengiriman') {
            if ($method === 'GET') {
                echo json_encode($conn->query("SELECT p.*, d.nama_dapur, s.nama_sekolah, m.nama_menu FROM pengiriman_harian p JOIN dapur_sppg d ON d.id=p.dapur_id JOIN sekolah s ON s.id=p.sekolah_id JOIN paket_menu m ON m.id=p.menu_id ORDER BY p.tanggal_kirim DESC, p.id DESC")->fetch_all(MYSQLI_ASSOC));
                exit;
            }
            $st = $conn->prepare("INSERT INTO pengiriman_harian (no_surat_jalan,tanggal_kirim,waktu_berangkat,waktu_sampai,dapur_id,sekolah_id,menu_id,jumlah_porsi_kirim,jumlah_porsi_diterima,nama_driver,no_kendaraan,nama_penerima_sekolah,status_pengiriman,catatan_kondisi) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $ws = !empty($data['waktu_sampai'])?$data['waktu_sampai']:null;
            $did=(int)$data['dapur_id']; $sid=(int)$data['sekolah_id']; $mid=(int)$data['menu_id']; $pk=(int)$data['jumlah_porsi_kirim'];
            $pt = ($data['jumlah_porsi_diterima'] ?? '') !== '' ? (int)$data['jumlah_porsi_diterima'] : null;
            $nk = !empty($data['no_kendaraan'])?$data['no_kendaraan']:null; $nps = !empty($data['nama_penerima_sekolah'])?$data['nama_penerima_sekolah']:null;
            $sp = $data['status_pengiriman'] ?? 'Diproses'; $ck = !empty($data['catatan_kondisi'])?$data['catatan_kondisi']:null;
            $st->bind_param("ssssiiiiisssss", $data['no_surat_jalan'],$data['tanggal_kirim'],$data['waktu_berangkat'],$ws,$did,$sid,$mid,$pk,$pt,$data['nama_driver'],$nk,$nps,$sp,$ck);
            $st->execute(); echo json_encode(['ok'=>true,'id'=>$conn->insert_id]); exit;
        }
        if (preg_match('#^pengiriman/(\d+)$#', $api, $m)) {
            $id = (int)$m[1];
            if ($method === 'PUT') {
                $st = $conn->prepare("UPDATE pengiriman_harian SET no_surat_jalan=?,tanggal_kirim=?,waktu_berangkat=?,waktu_sampai=?,dapur_id=?,sekolah_id=?,menu_id=?,jumlah_porsi_kirim=?,jumlah_porsi_diterima=?,nama_driver=?,no_kendaraan=?,nama_penerima_sekolah=?,status_pengiriman=?,catatan_kondisi=? WHERE id=?");
                $ws = !empty($data['waktu_sampai'])?$data['waktu_sampai']:null;
                $did=(int)$data['dapur_id']; $sid=(int)$data['sekolah_id']; $mid=(int)$data['menu_id']; $pk=(int)$data['jumlah_porsi_kirim'];
                $pt = ($data['jumlah_porsi_diterima'] ?? '') !== '' ? (int)$data['jumlah_porsi_diterima'] : null;
                $nk = !empty($data['no_kendaraan'])?$data['no_kendaraan']:null; $nps = !empty($data['nama_penerima_sekolah'])?$data['nama_penerima_sekolah']:null;
                $ck = !empty($data['catatan_kondisi'])?$data['catatan_kondisi']:null;
                $st->bind_param("ssssiiiiisssssi", $data['no_surat_jalan'],$data['tanggal_kirim'],$data['waktu_berangkat'],$ws,$did,$sid,$mid,$pk,$pt,$data['nama_driver'],$nk,$nps,$data['status_pengiriman'],$ck,$id);
                $st->execute(); echo json_encode(['ok'=>true]); exit;
            }
            $st = $conn->prepare("DELETE FROM pengiriman_harian WHERE id=?"); $st->bind_param("i",$id); $st->execute();
            echo json_encode(['ok'=>true]); exit;
        }

        // ANALYTICS
        if ($api === 'analytics') {
            $q1 = $conn->query("SELECT b.kode_bahan, b.nama_bahan, b.kategori, b.satuan, ROUND(SUM(p.jumlah_porsi_kirim * dmb.takaran_per_porsi), 2) AS total_kebutuhan, b.stok_gudang AS stok_tersedia_gudang, CASE WHEN b.stok_gudang >= SUM(p.jumlah_porsi_kirim * dmb.takaran_per_porsi) THEN 'Stok Aman' ELSE 'Perlu Pengadaan' END AS status_logistik FROM pengiriman_harian p JOIN detail_menu_bahan dmb ON dmb.menu_id=p.menu_id JOIN bahan_baku b ON b.id=dmb.bahan_id GROUP BY b.id,b.kode_bahan,b.nama_bahan,b.kategori,b.satuan,b.stok_gudang ORDER BY total_kebutuhan DESC")->fetch_all(MYSQLI_ASSOC);
            $q2 = $conn->query("SELECT s.npsn, s.nama_sekolah, s.jenjang, s.kecamatan, d.nama_dapur AS dapur_pembina FROM sekolah s JOIN dapur_sppg d ON d.id=s.dapur_id LEFT JOIN pengiriman_harian p ON p.sekolah_id=s.id AND p.tanggal_kirim='2026-11-28' AND p.status_pengiriman='Diterima Sesuai' WHERE p.id IS NULL")->fetch_all(MYSQLI_ASSOC);
            $q4 = $conn->query("SELECT d.kode_dapur, d.nama_dapur, d.wilayah_kecamatan, COUNT(DISTINCT s.id) AS jumlah_sekolah_binaan, COUNT(p.id) AS total_kali_kirim, COALESCE(SUM(p.jumlah_porsi_kirim),0) AS total_porsi_didistribusikan FROM dapur_sppg d LEFT JOIN sekolah s ON s.dapur_id=d.id LEFT JOIN pengiriman_harian p ON p.sekolah_id=s.id GROUP BY d.id,d.kode_dapur,d.nama_dapur,d.wilayah_kecamatan ORDER BY total_porsi_didistribusikan DESC")->fetch_all(MYSQLI_ASSOC);
            echo json_encode(['q1_bahan'=>$q1,'q2_belum'=>$q2,'q4_dapur'=>$q4]); exit;
        }

        http_response_code(404);
        echo json_encode(['ok'=>false,'error'=>'Endpoint tidak ditemukan']);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>MBG Control Center — Sistem Monitoring Makan Bergizi Gratis</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    body {
      font-family: 'Inter', sans-serif;
      background-color: #F1F5F9;
      color: #0F172A;
    }
    .nav-pill.active {
      background-color: #059669;
      color: #FFFFFF;
      font-weight: 700;
      box-shadow: 0 2px 8px rgba(5, 150, 105, 0.28);
    }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
  </style>
</head>
<body class="min-h-screen flex flex-col">

  <!-- TOP NAVBAR (Desain Original Emerald SaaS — Berbeda Total dari Theme Dosen) -->
  <header class="sticky top-0 z-40 bg-white/95 backdrop-blur border-b border-slate-200">
    <div class="max-w-[1360px] mx-auto px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-600 to-teal-500 text-white flex items-center justify-center font-extrabold text-sm shadow-sm">
          MBG
        </div>
        <div>
          <div class="font-extrabold text-sm sm:text-base text-slate-900 leading-tight">MBG Control Center</div>
          <div class="text-[11px] text-slate-500 font-medium">Monitoring Gizi &amp; Distribusi Sekolah • Kelompok 2</div>
        </div>
      </div>

      <div id="db-status" class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-100 border border-slate-200 text-[11px] font-semibold text-slate-700">
        <span class="w-2 h-2 rounded-full bg-slate-400 inline-block"></span>
        <span>Memeriksa DB...</span>
      </div>
    </div>

    <div class="max-w-[1360px] mx-auto px-4 sm:px-6 pb-2.5">
      <nav class="flex items-center gap-1.5 overflow-x-auto no-scrollbar">
        <button onclick="switchTab('dashboard')" id="nav-dashboard" class="nav-pill active px-3.5 py-2 rounded-lg text-xs font-semibold transition shrink-0 cursor-pointer">Dashboard</button>
        <button onclick="switchTab('dapur')" id="nav-dapur" class="nav-pill text-slate-600 hover:bg-slate-100 px-3.5 py-2 rounded-lg text-xs font-semibold transition shrink-0 cursor-pointer">Dapur SPPG</button>
        <button onclick="switchTab('sekolah')" id="nav-sekolah" class="nav-pill text-slate-600 hover:bg-slate-100 px-3.5 py-2 rounded-lg text-xs font-semibold transition shrink-0 cursor-pointer">Sekolah Penerima</button>
        <button onclick="switchTab('siswa')" id="nav-siswa" class="nav-pill text-slate-600 hover:bg-slate-100 px-3.5 py-2 rounded-lg text-xs font-semibold transition shrink-0 cursor-pointer">Siswa &amp; Alergi</button>
        <button onclick="switchTab('bahan')" id="nav-bahan" class="nav-pill text-slate-600 hover:bg-slate-100 px-3.5 py-2 rounded-lg text-xs font-semibold transition shrink-0 cursor-pointer">Bahan &amp; Bumbu</button>
        <button onclick="switchTab('menu')" id="nav-menu" class="nav-pill text-slate-600 hover:bg-slate-100 px-3.5 py-2 rounded-lg text-xs font-semibold transition shrink-0 cursor-pointer">Paket Menu</button>
        <button onclick="switchTab('pengiriman')" id="nav-pengiriman" class="nav-pill text-slate-600 hover:bg-slate-100 px-3.5 py-2 rounded-lg text-xs font-semibold transition shrink-0 cursor-pointer">Pengiriman Harian</button>
        <button onclick="switchTab('analytics')" id="nav-analytics" class="nav-pill text-slate-600 hover:bg-slate-100 px-3.5 py-2 rounded-lg text-xs font-semibold transition shrink-0 cursor-pointer">Analitik DQL</button>
      </nav>
    </div>
  </header>

  <!-- MAIN CONTENT -->
  <main class="flex-1 max-w-[1360px] w-full mx-auto p-4 sm:p-6 space-y-5">
    <div id="toast" class="fixed top-4 right-4 z-50 hidden px-4 py-3 rounded-xl text-xs font-bold shadow-lg"></div>

    <!-- TAB: DASHBOARD -->
    <section id="tab-dashboard" class="tab-panel space-y-5">
      <div class="bg-gradient-to-r from-slate-900 via-slate-800 to-emerald-950 text-white rounded-2xl p-6 shadow-sm flex flex-wrap items-center justify-between gap-4">
        <div>
          <span class="inline-block px-2.5 py-1 rounded-md bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 text-[10px] font-bold uppercase tracking-wider">Panel Superadmin • Database MySQL</span>
          <h1 class="text-xl sm:text-2xl font-extrabold mt-2 tracking-tight">Ringkasan Operasional Makan Bergizi Gratis</h1>
          <p class="text-xs text-slate-300 mt-1">10 Dapur SPPG Surabaya &amp; Sidoarjo • 20 Sekolah Binaan • 15.820 Siswa Terdaftar</p>
        </div>
        <button onclick="switchTab('pengiriman')" class="px-4 py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 text-xs font-extrabold transition cursor-pointer">+ Catat Pengiriman</button>
      </div>

      <div id="stats-grid" class="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4"></div>

      <!-- VISUAL BARS -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs">
          <div class="text-xs font-extrabold text-slate-800 uppercase tracking-wider mb-3">Beban Produksi Dapur SPPG</div>
          <div id="dapur-load-bars" class="space-y-3 text-xs"></div>
        </div>
        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs">
          <div class="text-xs font-extrabold text-slate-800 uppercase tracking-wider mb-3">Top 5 Alergi Pangan Siswa</div>
          <div id="allergy-bars" class="space-y-3 text-xs"></div>
        </div>
      </div>

      <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs">
        <div class="flex items-center justify-between mb-3">
          <h2 class="text-sm font-extrabold text-slate-900">Pengiriman Harian Terbaru</h2>
          <button onclick="switchTab('pengiriman')" class="text-xs font-bold text-emerald-600 hover:underline cursor-pointer">Lihat Semua &rarr;</button>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-xs text-left">
            <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
              <tr>
                <th class="py-2.5 px-3 font-bold">Surat Jalan</th>
                <th class="py-2.5 px-3 font-bold">Tanggal</th>
                <th class="py-2.5 px-3 font-bold">Dapur</th>
                <th class="py-2.5 px-3 font-bold">Sekolah</th>
                <th class="py-2.5 px-3 font-bold">Menu</th>
                <th class="py-2.5 px-3 font-bold">Porsi</th>
                <th class="py-2.5 px-3 font-bold">Status</th>
              </tr>
            </thead>
            <tbody id="recent-shipments-body" class="divide-y divide-slate-100"></tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- TAB: DAPUR -->
    <section id="tab-dapur" class="tab-panel hidden space-y-4">
      <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
        <div>
          <h1 class="text-lg font-extrabold text-slate-900">Data Dapur SPPG</h1>
          <p class="text-xs text-slate-500">10 unit dapur umum beserta kapasitas porsi harian</p>
        </div>
        <button onclick="openForm('dapur')" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">+ Tambah Dapur</button>
      </div>
      <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
            <tr>
              <th class="py-2.5 px-3">Kode</th><th class="py-2.5 px-3">Nama Dapur</th><th class="py-2.5 px-3">Penanggung Jawab</th>
              <th class="py-2.5 px-3">Kecamatan</th><th class="py-2.5 px-3">Sekolah Binaan</th><th class="py-2.5 px-3">Kapasitas</th>
              <th class="py-2.5 px-3">Status</th><th class="py-2.5 px-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody id="tbody-dapur" class="divide-y divide-slate-100"></tbody>
        </table>
      </div>
    </section>

    <!-- TAB: SEKOLAH -->
    <section id="tab-sekolah" class="tab-panel hidden space-y-4">
      <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
        <div>
          <h1 class="text-lg font-extrabold text-slate-900">Data Sekolah Penerima</h1>
          <p class="text-xs text-slate-500">20 sekolah binaan (2 sekolah per Dapur SPPG: SD + SMP/SMA)</p>
        </div>
        <button onclick="openForm('sekolah')" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">+ Tambah Sekolah</button>
      </div>
      <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
            <tr>
              <th class="py-2.5 px-3">NPSN</th><th class="py-2.5 px-3">Nama Sekolah</th><th class="py-2.5 px-3">Jenjang</th>
              <th class="py-2.5 px-3">Kecamatan</th><th class="py-2.5 px-3">Dapur Pembina</th><th class="py-2.5 px-3">Jml Siswa</th>
              <th class="py-2.5 px-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody id="tbody-sekolah" class="divide-y divide-slate-100"></tbody>
        </table>
      </div>
    </section>

    <!-- TAB: SISWA -->
    <section id="tab-siswa" class="tab-panel hidden space-y-4">
      <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
        <div>
          <h1 class="text-lg font-extrabold text-slate-900">Data Siswa &amp; Riwayat Alergi</h1>
          <p class="text-xs text-slate-500">15.820 data siswa lengkap dengan pencarian &amp; filter alergi</p>
        </div>
        <button onclick="openForm('siswa')" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">+ Tambah Siswa</button>
      </div>

      <div class="bg-white border border-slate-200 rounded-2xl p-3.5 shadow-xs flex flex-wrap items-center gap-3">
        <input id="siswa-search" type="text" placeholder="Cari nama, NISN, atau jenis alergi..." class="flex-1 min-w-[200px] bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-900" oninput="siswaPage=1; loadSiswa()" />
        <select id="siswa-filter-sekolah" class="bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2 text-xs text-slate-800 font-medium" onchange="siswaPage=1; loadSiswa()">
          <option value="">Semua Sekolah</option>
        </select>
        <label class="flex items-center gap-2 px-3.5 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-bold cursor-pointer">
          <input id="siswa-alergi-only" type="checkbox" onchange="siswaPage=1; loadSiswa()" class="accent-amber-600" />
          Hanya Siswa Alergi
        </label>
      </div>

      <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
            <tr>
              <th class="py-2.5 px-3">NISN</th><th class="py-2.5 px-3">Nama Siswa</th><th class="py-2.5 px-3">JK</th>
              <th class="py-2.5 px-3">Kelas</th><th class="py-2.5 px-3">Sekolah</th><th class="py-2.5 px-3">Riwayat Alergi</th>
              <th class="py-2.5 px-3">Status</th><th class="py-2.5 px-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody id="tbody-siswa" class="divide-y divide-slate-100"></tbody>
        </table>
        <div class="flex items-center justify-between mt-4 pt-3 border-t border-slate-200 text-xs text-slate-600 font-medium">
          <span id="siswa-page-info">-</span>
          <div class="flex gap-2">
            <button onclick="if(siswaPage>1){siswaPage--;loadSiswa()}" class="px-3.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold cursor-pointer">Prev</button>
            <button onclick="if(siswaPage*25<siswaTotal){siswaPage++;loadSiswa()}" class="px-3.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold cursor-pointer">Next</button>
          </div>
        </div>
      </div>
    </section>

    <!-- TAB: BAHAN BAKU -->
    <section id="tab-bahan" class="tab-panel hidden space-y-4">
      <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
        <div>
          <h1 class="text-lg font-extrabold text-slate-900">Bahan Baku &amp; Bumbu Dapur</h1>
          <p class="text-xs text-slate-500">Stok bahan pokok hingga garam, micin, gula, bawang, kecap &amp; lada</p>
        </div>
        <button onclick="openForm('bahan')" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">+ Tambah Bahan</button>
      </div>
      <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
            <tr>
              <th class="py-2.5 px-3">Kode</th><th class="py-2.5 px-3">Nama Bahan / Bumbu</th><th class="py-2.5 px-3">Kategori</th>
              <th class="py-2.5 px-3">Stok Gudang</th><th class="py-2.5 px-3">Satuan</th><th class="py-2.5 px-3">Harga Satuan</th>
              <th class="py-2.5 px-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody id="tbody-bahan" class="divide-y divide-slate-100"></tbody>
        </table>
      </div>
    </section>

    <!-- TAB: PAKET MENU -->
    <section id="tab-menu" class="tab-panel hidden space-y-4">
      <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
        <div>
          <h1 class="text-lg font-extrabold text-slate-900">Paket Menu MBG</h1>
          <p class="text-xs text-slate-500">Daftar paket makanan bergizi standar AKG &amp; komposisi resep (M:N)</p>
        </div>
        <button onclick="openForm('menu')" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">+ Tambah Menu</button>
      </div>
      <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
            <tr>
              <th class="py-2.5 px-3">Kode</th><th class="py-2.5 px-3">Nama Menu</th><th class="py-2.5 px-3">Kalori</th>
              <th class="py-2.5 px-3">Target</th><th class="py-2.5 px-3">Biaya / Porsi</th><th class="py-2.5 px-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody id="tbody-menu" class="divide-y divide-slate-100"></tbody>
        </table>
      </div>
    </section>

    <!-- TAB: PENGIRIMAN -->
    <section id="tab-pengiriman" class="tab-panel hidden space-y-4">
      <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3 shadow-xs">
        <div>
          <h1 class="text-lg font-extrabold text-slate-900">Pengiriman Harian MBG</h1>
          <p class="text-xs text-slate-500">Monitoring surat jalan, validasi porsi diterima &le; porsi kirim</p>
        </div>
        <button onclick="openForm('pengiriman')" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">+ Catat Pengiriman</button>
      </div>

      <div class="bg-white border border-slate-200 rounded-2xl p-3.5 shadow-xs flex flex-wrap items-center justify-between gap-3">
        <div class="flex gap-2">
          <button id="subtab-semua" onclick="togglePengirimanView('semua')" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-xs font-bold cursor-pointer">Semua Pengiriman</button>
          <button id="subtab-belum" onclick="togglePengirimanView('belum')" class="px-4 py-2 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer">Sekolah Belum Kirim</button>
        </div>
        <div id="belum-date-wrap" class="hidden flex items-center gap-2 text-xs">
          <span class="font-bold text-slate-600">Tanggal Cek:</span>
          <input id="belum-tanggal" type="date" value="2026-11-28" onchange="loadBelumKirim()" class="bg-slate-50 border border-slate-200 rounded-lg px-3 py-1.5 font-semibold text-slate-900" />
        </div>
      </div>

      <div id="wrap-semua-pengiriman" class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
            <tr>
              <th class="py-2.5 px-3">Surat Jalan</th><th class="py-2.5 px-3">Tanggal</th><th class="py-2.5 px-3">Dapur &rarr; Sekolah</th>
              <th class="py-2.5 px-3">Menu</th><th class="py-2.5 px-3">Kirim / Terima</th><th class="py-2.5 px-3">Driver</th>
              <th class="py-2.5 px-3">Status</th><th class="py-2.5 px-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody id="tbody-pengiriman" class="divide-y divide-slate-100"></tbody>
        </table>
      </div>

      <div id="wrap-belum-pengiriman" class="hidden bg-white border border-slate-200 rounded-2xl p-4 shadow-xs overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
            <tr>
              <th class="py-2.5 px-3">NPSN</th><th class="py-2.5 px-3">Nama Sekolah</th><th class="py-2.5 px-3">Jenjang</th>
              <th class="py-2.5 px-3">Dapur Pembina</th><th class="py-2.5 px-3">Siswa Aktif</th><th class="py-2.5 px-3 text-right">Aksi Cepat</th>
            </tr>
          </thead>
          <tbody id="tbody-belum-kirim" class="divide-y divide-slate-100"></tbody>
        </table>
      </div>
    </section>

    <!-- TAB: ANALITIK DQL -->
    <section id="tab-analytics" class="tab-panel hidden space-y-5">
      <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs">
        <h1 class="text-lg font-extrabold text-slate-900">Analitik Kueri DQL Lanjutan</h1>
        <p class="text-xs text-slate-500">Output langsung kueri JOIN, Agregasi, dan Subquery dari database MySQL</p>
      </div>

      <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs overflow-x-auto">
        <h2 class="text-xs font-extrabold text-emerald-700 uppercase tracking-wider mb-3">1. Kebutuhan Bahan Baku &amp; Bumbu (JOIN + SUM + GROUP BY)</h2>
        <table class="w-full text-xs text-left">
          <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
            <tr><th class="py-2 px-3">Kode</th><th class="py-2 px-3">Nama Bahan</th><th class="py-2 px-3">Kategori</th><th class="py-2 px-3">Total Kebutuhan</th><th class="py-2 px-3">Stok Gudang</th><th class="py-2 px-3">Status</th></tr>
          </thead>
          <tbody id="tbody-q1" class="divide-y divide-slate-100"></tbody>
        </table>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs overflow-x-auto">
          <h2 class="text-xs font-extrabold text-teal-700 uppercase tracking-wider mb-3">2. Sekolah Belum Terima (2026-11-28) — LEFT JOIN IS NULL</h2>
          <table class="w-full text-xs text-left">
            <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
              <tr><th class="py-2 px-3">NPSN</th><th class="py-2 px-3">Sekolah</th><th class="py-2 px-3">Jenjang</th><th class="py-2 px-3">Dapur</th></tr>
            </thead>
            <tbody id="tbody-q2" class="divide-y divide-slate-100"></tbody>
          </table>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs overflow-x-auto">
          <h2 class="text-xs font-extrabold text-slate-800 uppercase tracking-wider mb-3">3. Rekap Performa 10 Dapur SPPG (LEFT JOIN)</h2>
          <table class="w-full text-xs text-left">
            <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
              <tr><th class="py-2 px-3">Dapur</th><th class="py-2 px-3">Sekolah</th><th class="py-2 px-3">Kirim</th><th class="py-2 px-3">Total Porsi</th></tr>
            </thead>
            <tbody id="tbody-q4" class="divide-y divide-slate-100"></tbody>
          </table>
        </div>
      </div>
    </section>
  </main>

  <!-- MODAL FORM CRUD -->
  <div id="crud-modal" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 max-w-lg w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl">
      <div class="flex justify-between items-center pb-3 mb-4 border-b border-slate-200">
        <h3 id="modal-title" class="text-base font-extrabold text-slate-900">Form Data</h3>
        <button onclick="closeModal()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold flex items-center justify-center cursor-pointer">&times;</button>
      </div>
      <form id="crud-form" onsubmit="submitForm(event)" class="space-y-3 text-xs"></form>
    </div>
  </div>

  <!-- MODAL RESEP / DETAIL MENU BAHAN (M:N) -->
  <div id="resep-modal" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 max-w-xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl">
      <div class="flex justify-between items-center pb-3 mb-4 border-b border-slate-200">
        <div>
          <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">RELASI M:N (detail_menu_bahan)</span>
          <h3 id="resep-title" class="text-base font-extrabold text-slate-900 mt-1">Komposisi Bahan Menu</h3>
        </div>
        <button onclick="closeResepModal()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold flex items-center justify-center cursor-pointer">&times;</button>
      </div>
      <div class="overflow-x-auto mb-4">
        <table class="w-full text-xs text-left">
          <thead class="text-slate-500 bg-slate-50 border-y border-slate-200">
            <tr><th class="py-2 px-3">Bahan / Bumbu</th><th class="py-2 px-3">Takaran / Porsi</th><th class="py-2 px-3">Keterangan</th><th class="py-2 px-3 text-right">Hapus</th></tr>
          </thead>
          <tbody id="tbody-resep" class="divide-y divide-slate-100"></tbody>
        </table>
      </div>
      <form onsubmit="addResepItem(event)" class="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-2.5 text-xs">
        <div class="font-bold text-emerald-700">+ Tambah Bahan / Bumbu ke Menu Ini</div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
          <select id="resep-bahan-id" required class="bg-white border border-slate-200 rounded-lg px-3 py-2 text-slate-900 font-medium"></select>
          <input id="resep-takaran" type="number" step="0.001" placeholder="Takaran per porsi (mis. 0.080)" required class="bg-white border border-slate-200 rounded-lg px-3 py-2 text-slate-900" />
        </div>
        <div class="flex gap-2">
          <input id="resep-ket" type="text" placeholder="Keterangan (opsional)" class="flex-1 bg-white border border-slate-200 rounded-lg px-3 py-2 text-slate-900" />
          <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">Tambah</button>
        </div>
      </form>
    </div>
  </div>

<script>
let lookups = { dapur_list: [], sekolah_list: [], menu_list: [], bahan_list: [] };
let cacheData = {};
let activeEntity = '';
let editId = null;
let siswaPage = 1;
let siswaTotal = 0;

function toast(msg, ok = true) {
  const el = document.getElementById('toast');
  el.textContent = msg;
  el.className = `fixed top-4 right-4 z-50 px-4 py-3 rounded-xl text-xs font-bold shadow-lg ${ok ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'}`;
  el.classList.remove('hidden');
  setTimeout(() => el.classList.add('hidden'), 3000);
}

async function api(url, opts = {}) {
  const res = await fetch(url, { headers: { 'Content-Type': 'application/json' }, ...opts });
  const data = await res.json();
  if (!res.ok) throw new Error(data.error || 'Terjadi kesalahan');
  return data;
}

function switchTab(tab) {
  document.querySelectorAll('.tab-panel').forEach(p => p.classList.add('hidden'));
  document.querySelectorAll('.nav-pill').forEach(b => {
    b.classList.remove('active');
    b.classList.add('text-slate-600', 'hover:bg-slate-100');
  });
  document.getElementById('tab-' + tab).classList.remove('hidden');
  const activeBtn = document.getElementById('nav-' + tab);
  activeBtn.classList.add('active');
  activeBtn.classList.remove('text-slate-600', 'hover:bg-slate-100');

  if (tab === 'dashboard') loadDashboard();
  else if (tab === 'dapur') loadDapur();
  else if (tab === 'sekolah') loadSekolah();
  else if (tab === 'siswa') loadSiswa();
  else if (tab === 'bahan') loadBahan();
  else if (tab === 'menu') loadMenu();
  else if (tab === 'pengiriman') loadPengiriman();
  else if (tab === 'analytics') loadAnalytics();
}

async function checkHealth() {
  try {
    const res = await api('?api=health');
    document.getElementById('db-status').innerHTML = `<span class="w-2 h-2 rounded-full bg-emerald-500 inline-block"></span><span>MySQL: <b>${res.info.db}</b></span>`;
  } catch (e) {
    document.getElementById('db-status').innerHTML = `<span class="w-2 h-2 rounded-full bg-rose-500 inline-block"></span><span class="text-rose-600">DB Error</span>`;
  }
}

async function loadDashboard() {
  const d = await api('?api=dashboard');
  lookups = d.lookups;
  const sel = document.getElementById('siswa-filter-sekolah');
  if (sel.options.length <= 1) {
    lookups.sekolah_list.forEach(s => sel.insertAdjacentHTML('beforeend', `<option value="${s.id}">${s.nama_sekolah}</option>`));
  }
  const s = d.stats;
  const cards = [
    ['Dapur SPPG', s.dapur, 'Unit aktif Surabaya & Sidoarjo', 'text-emerald-600'],
    ['Sekolah Penerima', s.sekolah, 'Tepat 2 sekolah / dapur', 'text-teal-600'],
    ['Total Siswa', s.siswa.toLocaleString('id-ID'), `${s.siswa_alergi} siswa alergi`, 'text-slate-900'],
    ['Bahan & Bumbu', s.bahan, `${s.menu} paket menu AKG`, 'text-amber-600'],
  ];
  document.getElementById('stats-grid').innerHTML = cards.map(([t, v, sub, col]) => `
    <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
      <div class="text-[11px] font-bold text-slate-500 uppercase">${t}</div>
      <div class="text-2xl sm:text-3xl font-extrabold ${col} mt-1">${v}</div>
      <div class="text-[11px] text-slate-500 font-medium mt-1">${sub}</div>
    </div>
  `).join('');

  document.getElementById('recent-shipments-body').innerHTML = d.recent_shipments.map(r => `
    <tr class="hover:bg-slate-50">
      <td class="py-2.5 px-3 font-bold text-emerald-700">${r.no_surat_jalan}</td>
      <td class="py-2.5 px-3">${r.tanggal_kirim}</td>
      <td class="py-2.5 px-3 font-medium">${r.nama_dapur}</td>
      <td class="py-2.5 px-3">${r.nama_sekolah}</td>
      <td class="py-2.5 px-3">${r.nama_menu}</td>
      <td class="py-2.5 px-3 font-bold">${r.jumlah_porsi_kirim}</td>
      <td class="py-2.5 px-3"><span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">${r.status_pengiriman}</span></td>
    </tr>
  `).join('');

  document.getElementById('dapur-load-bars').innerHTML = (d.dapur_load || []).map(x => {
    const pct = Math.min(100, Math.round((x.total_siswa / x.kapasitas_porsi_harian) * 100));
    return `<div>
      <div class="flex justify-between font-semibold mb-1 text-slate-700"><span>${x.nama_dapur}</span><span class="text-emerald-700 font-bold">${x.total_siswa} / ${x.kapasitas_porsi_harian} (${pct}%)</span></div>
      <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full bg-emerald-600 rounded-full" style="width:${pct}%"></div></div>
    </div>`;
  }).join('');

  const maxAl = Math.max(1, ...((d.allergy_stats || []).map(a => a.jumlah)));
  document.getElementById('allergy-bars').innerHTML = (d.allergy_stats || []).map(a => {
    const pct = Math.round((a.jumlah / maxAl) * 100);
    return `<div>
      <div class="flex justify-between font-semibold mb-1 text-slate-700"><span>${a.jenis}</span><span class="text-amber-700 font-bold">${a.jumlah} siswa</span></div>
      <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full bg-amber-500 rounded-full" style="width:${pct}%"></div></div>
    </div>`;
  }).join('');
}

async function loadDapur() {
  const rows = await api('?api=dapur');
  cacheData.dapur = rows;
  document.getElementById('tbody-dapur').innerHTML = rows.map(r => `
    <tr class="hover:bg-slate-50">
      <td class="py-2.5 px-3 font-bold text-emerald-700">${r.kode_dapur}</td>
      <td class="py-2.5 px-3 font-semibold">${r.nama_dapur}</td>
      <td class="py-2.5 px-3">${r.penanggung_jawab}</td>
      <td class="py-2.5 px-3">${r.wilayah_kecamatan}</td>
      <td class="py-2.5 px-3">${r.jumlah_sekolah} sekolah</td>
      <td class="py-2.5 px-3 font-bold">${r.kapasitas_porsi_harian}</td>
      <td class="py-2.5 px-3"><span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold">${r.status_aktif}</span></td>
      <td class="py-2.5 px-3 text-right whitespace-nowrap">
        <button onclick="openForm('dapur', ${r.id})" class="text-emerald-700 font-bold hover:underline mr-2 cursor-pointer">Edit</button>
        <button onclick="delItem('dapur', ${r.id})" class="text-rose-600 font-bold hover:underline cursor-pointer">Hapus</button>
      </td>
    </tr>
  `).join('');
}

async function loadSekolah() {
  const rows = await api('?api=sekolah');
  cacheData.sekolah = rows;
  document.getElementById('tbody-sekolah').innerHTML = rows.map(r => `
    <tr class="hover:bg-slate-50">
      <td class="py-2.5 px-3 font-bold text-emerald-700">${r.npsn}</td>
      <td class="py-2.5 px-3 font-semibold">${r.nama_sekolah}</td>
      <td class="py-2.5 px-3"><span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold">${r.jenjang}</span></td>
      <td class="py-2.5 px-3">${r.kecamatan}</td>
      <td class="py-2.5 px-3">${r.nama_dapur}</td>
      <td class="py-2.5 px-3 font-bold">${Number(r.jumlah_siswa).toLocaleString('id-ID')}</td>
      <td class="py-2.5 px-3 text-right whitespace-nowrap">
        <button onclick="openForm('sekolah', ${r.id})" class="text-emerald-700 font-bold hover:underline mr-2 cursor-pointer">Edit</button>
        <button onclick="delItem('sekolah', ${r.id})" class="text-rose-600 font-bold hover:underline cursor-pointer">Hapus</button>
      </td>
    </tr>
  `).join('');
}

async function loadSiswa() {
  const q = encodeURIComponent(document.getElementById('siswa-search').value);
  const sk = document.getElementById('siswa-filter-sekolah').value;
  const al = document.getElementById('siswa-alergi-only').checked ? '1' : '0';
  const res = await api(`?api=siswa&q=${q}&sekolah_id=${sk}&alergi_only=${al}&page=${siswaPage}&limit=25`);
  siswaTotal = res.total;
  cacheData.siswa = res.rows;
  document.getElementById('siswa-page-info').textContent = `Halaman ${res.page} • Total ${res.total.toLocaleString('id-ID')} siswa`;
  document.getElementById('tbody-siswa').innerHTML = res.rows.map(r => `
    <tr class="hover:bg-slate-50">
      <td class="py-2.5 px-3 font-mono font-bold text-emerald-700">${r.nisn}</td>
      <td class="py-2.5 px-3 font-semibold">${r.nama_siswa}</td>
      <td class="py-2.5 px-3">${r.jenis_kelamin}</td>
      <td class="py-2.5 px-3">${r.kelas}</td>
      <td class="py-2.5 px-3">${r.nama_sekolah}</td>
      <td class="py-2.5 px-3">${r.riwayat_alergi ? `<span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold text-[10.5px]">${r.riwayat_alergi}</span>` : '<span class="text-slate-400">-</span>'}</td>
      <td class="py-2.5 px-3">${r.status_penerima}</td>
      <td class="py-2.5 px-3 text-right whitespace-nowrap">
        <button onclick="openForm('siswa', ${r.id})" class="text-emerald-700 font-bold hover:underline mr-2 cursor-pointer">Edit</button>
        <button onclick="delItem('siswa', ${r.id})" class="text-rose-600 font-bold hover:underline cursor-pointer">Hapus</button>
      </td>
    </tr>
  `).join('');
}

async function loadBahan() {
  const rows = await api('?api=bahan');
  cacheData.bahan = rows;
  document.getElementById('tbody-bahan').innerHTML = rows.map(r => `
    <tr class="hover:bg-slate-50">
      <td class="py-2.5 px-3 font-bold text-emerald-700">${r.kode_bahan}</td>
      <td class="py-2.5 px-3 font-semibold">${r.nama_bahan}</td>
      <td class="py-2.5 px-3"><span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold">${r.kategori}</span></td>
      <td class="py-2.5 px-3 font-bold">${Number(r.stok_gudang).toLocaleString('id-ID')}</td>
      <td class="py-2.5 px-3">${r.satuan}</td>
      <td class="py-2.5 px-3">Rp ${Number(r.harga_satuan).toLocaleString('id-ID')}</td>
      <td class="py-2.5 px-3 text-right whitespace-nowrap">
        <button onclick="openForm('bahan', ${r.id})" class="text-emerald-700 font-bold hover:underline mr-2 cursor-pointer">Edit</button>
        <button onclick="delItem('bahan', ${r.id})" class="text-rose-600 font-bold hover:underline cursor-pointer">Hapus</button>
      </td>
    </tr>
  `).join('');
}

async function loadMenu() {
  const rows = await api('?api=menu');
  cacheData.menu = rows;
  document.getElementById('tbody-menu').innerHTML = rows.map(r => `
    <tr class="hover:bg-slate-50">
      <td class="py-2.5 px-3 font-bold text-emerald-700">${r.kode_menu}</td>
      <td class="py-2.5 px-3 font-semibold">${r.nama_menu}</td>
      <td class="py-2.5 px-3">${r.kalori_total} kkal</td>
      <td class="py-2.5 px-3">${r.target_jenjang}</td>
      <td class="py-2.5 px-3 font-bold">Rp ${Number(r.biaya_porsi).toLocaleString('id-ID')}</td>
      <td class="py-2.5 px-3 text-right whitespace-nowrap">
        <button onclick="openResep(${r.id}, '${r.nama_menu.replace(/'/g, "\\'")}')" class="px-2.5 py-1 rounded-lg bg-teal-50 text-teal-800 border border-teal-200 font-bold hover:bg-teal-100 mr-2 cursor-pointer">Resep (M:N)</button>
        <button onclick="openForm('menu', ${r.id})" class="text-emerald-700 font-bold hover:underline mr-2 cursor-pointer">Edit</button>
        <button onclick="delItem('menu', ${r.id})" class="text-rose-600 font-bold hover:underline cursor-pointer">Hapus</button>
      </td>
    </tr>
  `).join('');
}

let activeMenuId = null;
async function openResep(menuId, menuName) {
  activeMenuId = menuId;
  document.getElementById('resep-title').textContent = menuName;
  const sel = document.getElementById('resep-bahan-id');
  sel.innerHTML = (lookups.bahan_list || []).map(b => `<option value="${b.id}">${b.nama_bahan} (${b.satuan})</option>`).join('');
  await refreshResepRows();
  document.getElementById('resep-modal').classList.remove('hidden');
  document.getElementById('resep-modal').classList.add('flex');
}
function closeResepModal() {
  document.getElementById('resep-modal').classList.add('hidden');
  document.getElementById('resep-modal').classList.remove('flex');
}
async function refreshResepRows() {
  const rows = await api(`?api=menu/${activeMenuId}/bahan`);
  document.getElementById('tbody-resep').innerHTML = rows.length ? rows.map(r => `
    <tr>
      <td class="py-2 px-3 font-semibold">${r.nama_bahan}</td>
      <td class="py-2 px-3 font-bold text-emerald-700">${r.takaran_per_porsi} ${r.satuan}</td>
      <td class="py-2 px-3 text-slate-500">${r.keterangan || '-'}</td>
      <td class="py-2 px-3 text-right"><button onclick="delResepItem(${r.id})" class="text-rose-600 font-bold hover:underline cursor-pointer">Hapus</button></td>
    </tr>
  `).join('') : `<tr><td colspan="4" class="py-3 text-center text-slate-400">Belum ada komposisi bahan</td></tr>`;
}
async function addResepItem(e) {
  e.preventDefault();
  try {
    await api(`?api=menu/${activeMenuId}/bahan`, {
      method: 'POST',
      body: JSON.stringify({
        bahan_id: document.getElementById('resep-bahan-id').value,
        takaran_per_porsi: document.getElementById('resep-takaran').value,
        keterangan: document.getElementById('resep-ket').value
      })
    });
    document.getElementById('resep-takaran').value = '';
    document.getElementById('resep-ket').value = '';
    toast('Bahan berhasil ditambahkan ke resep!');
    await refreshResepRows();
  } catch (err) { toast(err.message, false); }
}
async function delResepItem(dmbId) {
  await api(`?api=menu/bahan/${dmbId}`, { method: 'DELETE' });
  toast('Bahan dihapus dari resep!');
  await refreshResepRows();
}

function togglePengirimanView(mode) {
  const isBelum = mode === 'belum';
  document.getElementById('wrap-semua-pengiriman').classList.toggle('hidden', isBelum);
  document.getElementById('wrap-belum-pengiriman').classList.toggle('hidden', !isBelum);
  document.getElementById('belum-date-wrap').classList.toggle('hidden', !isBelum);
  document.getElementById('subtab-semua').className = `px-4 py-2 rounded-lg text-xs font-bold cursor-pointer ${!isBelum ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-700'}`;
  document.getElementById('subtab-belum').className = `px-4 py-2 rounded-lg text-xs font-bold cursor-pointer ${isBelum ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-700'}`;
  if (isBelum) loadBelumKirim();
}

async function loadBelumKirim() {
  const tgl = document.getElementById('belum-tanggal').value || '2026-11-28';
  const rows = await api(`?api=pengiriman/belum&tanggal=${tgl}`);
  document.getElementById('tbody-belum-kirim').innerHTML = rows.length ? rows.map(r => `
    <tr class="hover:bg-slate-50">
      <td class="py-2.5 px-3 font-mono">${r.npsn}</td>
      <td class="py-2.5 px-3 font-semibold">${r.nama_sekolah}</td>
      <td class="py-2.5 px-3"><span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold">${r.jenjang}</span></td>
      <td class="py-2.5 px-3">${r.nama_dapur}</td>
      <td class="py-2.5 px-3 font-bold">${r.jml_siswa} siswa</td>
      <td class="py-2.5 px-3 text-right"><button onclick="quickKirim(${r.dapur_id}, ${r.sekolah_id}, ${r.jml_siswa}, '${tgl}')" class="px-3 py-1 rounded-lg bg-emerald-600 text-white font-bold cursor-pointer">+ Kirim Sekarang</button></td>
    </tr>
  `).join('') : `<tr><td colspan="6" class="py-4 text-center text-emerald-600 font-bold">Semua sekolah sudah terjadwal di tanggal ${tgl}!</td></tr>`;
}

function quickKirim(dapurId, sekolahId, jmlSiswa, tgl) {
  openForm('pengiriman');
  const f = document.getElementById('crud-form');
  f.querySelector('[name="dapur_id"]').value = dapurId;
  f.querySelector('[name="sekolah_id"]').value = sekolahId;
  f.querySelector('[name="jumlah_porsi_kirim"]').value = jmlSiswa;
  f.querySelector('[name="tanggal_kirim"]').value = tgl;
  f.querySelector('[name="no_surat_jalan"]').value = 'SJ-' + tgl.replace(/-/g, '') + '-' + Math.floor(100 + Math.random() * 899);
}

async function loadPengiriman() {
  const rows = await api('?api=pengiriman');
  cacheData.pengiriman = rows;
  document.getElementById('tbody-pengiriman').innerHTML = rows.map(r => `
    <tr class="hover:bg-slate-50">
      <td class="py-2.5 px-3 font-bold text-emerald-700">${r.no_surat_jalan}</td>
      <td class="py-2.5 px-3">${r.tanggal_kirim}</td>
      <td class="py-2.5 px-3"><b>${r.nama_dapur}</b> &rarr; ${r.nama_sekolah}</td>
      <td class="py-2.5 px-3">${r.nama_menu}</td>
      <td class="py-2.5 px-3 font-bold">${r.jumlah_porsi_kirim} / ${r.jumlah_porsi_diterima ?? '-'}</td>
      <td class="py-2.5 px-3">${r.nama_driver}</td>
      <td class="py-2.5 px-3"><span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">${r.status_pengiriman}</span></td>
      <td class="py-2.5 px-3 text-right whitespace-nowrap">
        <button onclick="openForm('pengiriman', ${r.id})" class="text-emerald-700 font-bold hover:underline mr-2 cursor-pointer">Edit</button>
        <button onclick="delItem('pengiriman', ${r.id})" class="text-rose-600 font-bold hover:underline cursor-pointer">Hapus</button>
      </td>
    </tr>
  `).join('');
}

async function loadAnalytics() {
  const d = await api('?api=analytics');
  document.getElementById('tbody-q1').innerHTML = d.q1_bahan.map(r => `
    <tr class="hover:bg-slate-50">
      <td class="py-2 px-3 font-bold text-emerald-700">${r.kode_bahan}</td>
      <td class="py-2 px-3 font-semibold">${r.nama_bahan}</td>
      <td class="py-2 px-3">${r.kategori}</td>
      <td class="py-2 px-3 font-bold">${r.total_kebutuhan} ${r.satuan}</td>
      <td class="py-2 px-3">${r.stok_tersedia_gudang} ${r.satuan}</td>
      <td class="py-2 px-3"><span class="px-2 py-0.5 rounded text-[10px] font-bold ${r.status_logistik==='Stok Aman'?'bg-emerald-100 text-emerald-800':'bg-rose-100 text-rose-700'}">${r.status_logistik}</span></td>
    </tr>
  `).join('');
  document.getElementById('tbody-q2').innerHTML = d.q2_belum.map(r => `
    <tr class="hover:bg-slate-50"><td class="py-2 px-3 font-mono">${r.npsn}</td><td class="py-2 px-3 font-semibold">${r.nama_sekolah}</td><td class="py-2 px-3">${r.jenjang}</td><td class="py-2 px-3">${r.dapur_pembina}</td></tr>
  `).join('');
  document.getElementById('tbody-q4').innerHTML = d.q4_dapur.map(r => `
    <tr class="hover:bg-slate-50"><td class="py-2 px-3 font-semibold">${r.nama_dapur}</td><td class="py-2 px-3">${r.jumlah_sekolah_binaan}</td><td class="py-2 px-3">${r.total_kali_kirim}x</td><td class="py-2 px-3 font-bold text-emerald-700">${Number(r.total_porsi_didistribusikan).toLocaleString('id-ID')}</td></tr>
  `).join('');
}

function field(name, label, val = '', type = 'text', opts = null) {
  const cls = 'w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-900 font-medium mt-1';
  if (opts) {
    return `<div><label class="text-slate-600 font-bold">${label}</label><select name="${name}" class="${cls}">${opts.map(([ov, ol]) => `<option value="${ov}" ${String(val)===String(ov)?'selected':''}>${ol}</option>`).join('')}</select></div>`;
  }
  return `<div><label class="text-slate-600 font-bold">${label}</label><input name="${name}" type="${type}" value="${val ?? ''}" class="${cls}" ${name==='riwayat_alergi'||name==='waktu_sampai'||name==='jumlah_porsi_diterima'||name==='nama_penerima_sekolah'||name==='catatan_kondisi'||name==='no_kendaraan'||name==='deskripsi_komposisi'?'':'required'} /></div>`;
}

function openForm(entity, id = null) {
  activeEntity = entity;
  editId = id;
  const item = id ? (cacheData[entity] || []).find(x => x.id === id) || {} : {};
  document.getElementById('modal-title').textContent = (id ? 'Edit ' : 'Tambah ') + entity.toUpperCase();
  const f = document.getElementById('crud-form');

  const dapurOpts = lookups.dapur_list.map(d => [d.id, d.nama_dapur]);
  const sekolahOpts = lookups.sekolah_list.map(s => [s.id, s.nama_sekolah]);
  const menuOpts = lookups.menu_list.map(m => [m.id, m.nama_menu]);

  if (entity === 'dapur') {
    f.innerHTML = field('kode_dapur','Kode Dapur',item.kode_dapur) + field('nama_dapur','Nama Dapur',item.nama_dapur) +
      field('penanggung_jawab','Penanggung Jawab',item.penanggung_jawab) + field('alamat','Alamat',item.alamat) +
      field('wilayah_kecamatan','Kecamatan',item.wilayah_kecamatan) + field('kontak_telepon','Kontak',item.kontak_telepon) +
      field('kapasitas_porsi_harian','Kapasitas Porsi Harian',item.kapasitas_porsi_harian||2000,'number') +
      field('status_aktif','Status',item.status_aktif||'Aktif','select',[['Aktif','Aktif'],['Nonaktif','Nonaktif']]);
  } else if (entity === 'sekolah') {
    f.innerHTML = field('npsn','NPSN',item.npsn) + field('nama_sekolah','Nama Sekolah',item.nama_sekolah) +
      field('jenjang','Jenjang',item.jenjang||'SD','select',[['SD','SD'],['SMP','SMP'],['SMA','SMA'],['SMK','SMK']]) +
      field('alamat','Alamat',item.alamat) + field('kecamatan','Kecamatan',item.kecamatan) +
      field('nama_kepsek','Kepala Sekolah',item.nama_kepsek) + field('kontak_sekolah','Kontak',item.kontak_sekolah) +
      field('dapur_id','Dapur Pembina',item.dapur_id,'select',dapurOpts);
  } else if (entity === 'siswa') {
    f.innerHTML = field('nisn','NISN',item.nisn) + field('nama_siswa','Nama Siswa',item.nama_siswa) +
      field('jenis_kelamin','Jenis Kelamin',item.jenis_kelamin||'L','select',[['L','Laki-laki'],['P','Perempuan']]) +
      field('kelas','Kelas',item.kelas) + field('sekolah_id','Sekolah',item.sekolah_id,'select',sekolahOpts) +
      field('riwayat_alergi','Riwayat Alergi (kosongkan jika tidak ada)',item.riwayat_alergi) +
      field('status_penerima','Status',item.status_penerima||'Aktif','select',[['Aktif','Aktif'],['Cuti','Cuti'],['Pindah','Pindah']]);
  } else if (entity === 'bahan') {
    f.innerHTML = field('kode_bahan','Kode Bahan',item.kode_bahan) + field('nama_bahan','Nama Bahan / Bumbu',item.nama_bahan) +
      field('kategori','Kategori',item.kategori||'Bumbu & Minyak','select',[['Karbohidrat','Karbohidrat'],['Protein Hewani','Protein Hewani'],['Protein Nabati','Protein Nabati'],['Sayuran','Sayuran'],['Buah','Buah'],['Bumbu & Minyak','Bumbu & Minyak']]) +
      field('satuan','Satuan',item.satuan||'kg','select',[['kg','kg'],['gram','gram'],['liter','liter'],['butir','butir'],['ikat','ikat']]) +
      field('stok_gudang','Stok Gudang',item.stok_gudang||0,'number') + field('harga_satuan','Harga Satuan',item.harga_satuan||0,'number');
  } else if (entity === 'menu') {
    f.innerHTML = field('kode_menu','Kode Menu',item.kode_menu) + field('nama_menu','Nama Menu',item.nama_menu) +
      field('deskripsi_komposisi','Deskripsi Komposisi',item.deskripsi_komposisi) +
      field('kalori_total','Kalori (kkal)',item.kalori_total||650,'number') +
      field('target_jenjang','Target Jenjang',item.target_jenjang||'Semua','select',[['Semua','Semua'],['SD','SD'],['SMP','SMP'],['SMA','SMA']]) +
      field('biaya_porsi','Biaya Porsi (Rp)',item.biaya_porsi||15000,'number');
  } else if (entity === 'pengiriman') {
    f.innerHTML = field('no_surat_jalan','No Surat Jalan',item.no_surat_jalan) +
      field('tanggal_kirim','Tanggal Kirim',item.tanggal_kirim||'2026-12-07','date') +
      field('waktu_berangkat','Waktu Berangkat',item.waktu_berangkat||'07:30:00') +
      field('waktu_sampai','Waktu Sampai',item.waktu_sampai) +
      field('dapur_id','Dapur',item.dapur_id,'select',dapurOpts) +
      field('sekolah_id','Sekolah',item.sekolah_id,'select',sekolahOpts) +
      field('menu_id','Paket Menu',item.menu_id,'select',menuOpts) +
      field('jumlah_porsi_kirim','Jumlah Porsi Kirim',item.jumlah_porsi_kirim||225,'number') +
      field('jumlah_porsi_diterima','Jumlah Porsi Diterima (<= Porsi Kirim)',item.jumlah_porsi_diterima,'number') +
      field('nama_driver','Nama Driver',item.nama_driver) + field('no_kendaraan','No Kendaraan',item.no_kendaraan) +
      field('nama_penerima_sekolah','Penerima di Sekolah',item.nama_penerima_sekolah) +
      field('status_pengiriman','Status',item.status_pengiriman||'Diproses','select',[['Diproses','Diproses'],['Dalam Perjalanan','Dalam Perjalanan'],['Diterima Sesuai','Diterima Sesuai'],['Diterima Selisih','Diterima Selisih'],['Dibatalkan','Dibatalkan']]) +
      field('catatan_kondisi','Catatan Kondisi',item.catatan_kondisi);
  }
  f.insertAdjacentHTML('beforeend', `<div class="pt-3 flex justify-end gap-2"><button type="button" onclick="closeModal()" class="px-4 py-2 rounded-lg bg-slate-100 text-slate-700 font-bold cursor-pointer">Batal</button><button type="submit" class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">Simpan</button></div>`);
  document.getElementById('crud-modal').classList.remove('hidden');
  document.getElementById('crud-modal').classList.add('flex');
}

function closeModal() {
  document.getElementById('crud-modal').classList.add('hidden');
  document.getElementById('crud-modal').classList.remove('flex');
}

async function submitForm(e) {
  e.preventDefault();
  const payload = Object.fromEntries(new FormData(e.target).entries());
  try {
    const url = editId ? `?api=${activeEntity}/${editId}` : `?api=${activeEntity}`;
    await api(url, { method: editId ? 'PUT' : 'POST', body: JSON.stringify(payload) });
    closeModal();
    toast('Data berhasil disimpan!');
    switchTab(activeEntity);
  } catch (err) {
    toast(err.message, false);
  }
}

async function delItem(entity, id) {
  if (!confirm('Yakin ingin menghapus data ini?')) return;
  try {
    await api(`?api=${entity}/${id}`, { method: 'DELETE' });
    toast('Data berhasil dihapus!');
    switchTab(entity);
  } catch (err) {
    toast(err.message, false);
  }
}

checkHealth();
loadDashboard();
</script>
</body>
</html>
