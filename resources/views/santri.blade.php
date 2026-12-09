<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>An-Nur Smart · Santri</title>

    {{-- PWA --}}
    {{-- Warna chrome peramban mengikuti layar pembuka & bilah kepala portal
         santri. Sebelumnya #0F766E — warna aplikasi GURU, yang ikut
         tersalin ke sini dan membuat bilah status HP berwarna tosca di atas
         aplikasi yang seluruhnya biru. --}}
    <meta name="theme-color" content="#0A27A6">
    <link rel="manifest" href="/santri-manifest.json">
    <link rel="icon" href="/guru-icon-192.png">

    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="An-Nur Santri">
    <link rel="apple-touch-icon" href="/guru-icon-192.png">

    {{-- Huruf merek dimuat dari HTML, bukan hanya lewat @import di
         santri.css. Lewat @import ia baru mulai diunduh SETELAH berkas CSS
         selesai diunduh — antrean bertingkat yang membuat layar pembuka
         sempat tampil dengan huruf sistem lalu berganti di depan mata. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;800&display=swap">

    {{-- ══ Layar pembuka ══════════════════════════════════════════════════
         Ditulis LANGSUNG di HTML dengan gayanya sendiri, bukan sebagai
         komponen Vue. Komponen Vue baru tergambar setelah berkas JS selesai
         diunduh, jadi urutan yang dilihat pengguna akan jadi: layar putih →
         layar pembuka → aplikasi. Layar putih itu persis hal yang hendak
         ditutupi layar pembuka.

         Dibuang dari DOM setelah memudar — bukan sekadar disembunyikan —
         supaya tidak pernah menangkap fokus papan ketik atau pembaca layar.
         Isinya aria-hidden dan wadahnya membawa satu kalimat utuh: pembaca
         layar tidak perlu mengeja logo, nama, dan keterangan satu per satu. --}}
    <style>
        html { background: #E4ECF9; }
        @media (prefers-color-scheme: dark) { html { background: #0C1018; } }

        #pembuka {
            position: fixed; inset: 0; z-index: 9999;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 26px; overflow: hidden;
            padding: max(24px, env(safe-area-inset-top)) 24px max(24px, env(safe-area-inset-bottom));
            background: linear-gradient(158deg, #0A27A6 0%, #0129AB 40%, #0245BB 70%, #05B2EC 165%);
            color: #fff;
            font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, -apple-system, sans-serif;
            transition: opacity .42s ease, transform .42s ease;
        }
        /* Cahaya lembut dari atas: memberi arah pada bidang datar supaya
           tidak terbaca sebagai blok warna. */
        #pembuka::before {
            content: ''; position: absolute; left: 50%; top: -22%;
            width: 120vw; height: 70vh; transform: translateX(-50%);
            background: radial-gradient(50% 50% at 50% 50%, rgba(255,255,255,.17), transparent 70%);
            pointer-events: none;
        }
        /* Kilau yang menyapu sekali — gerak yang sama dengan panel kaca di
           seluruh portal, jadi pembukaannya terasa satu keluarga dengan isinya. */
        .pembuka-kilap {
            position: absolute; inset: -20% -60%;
            background: linear-gradient(112deg, transparent 38%, rgba(255,255,255,.16) 50%, transparent 62%);
            animation: sapu 2.1s cubic-bezier(.22,.61,.36,1) .25s both;
            pointer-events: none;
        }
        @keyframes sapu { from { transform: translateX(-42%); } to { transform: translateX(42%); } }

        /* Jaraknya TIDAK seragam, dan itu disengaja. Dengan satu gap yang
           sama, keterangan mengambang sejauh lencana dari namanya, seolah
           tiga hal yang tidak saling berhubungan. Padahal "An-Nur Smart
           System" adalah keterangan DARI "Muballighpreneur": ia harus
           menempel padanya (7px) dan keduanya bersama-sama berjarak dari
           lencana (20px). Itulah yang membuat tiga benda terbaca sebagai
           dua kelompok, bukan tiga baris yang kebetulan bertumpuk. */
        .pembuka-isi { position: relative; display: grid; justify-items: center; text-align: center; }

        /* Lencana, bukan strip logo.
           Berkas logo-pondok.png berukuran 374×62 — lajur sangat lebar dan
           sangat tipis. Di bawah nama setebal 30px ia terbaca kecil dan
           timpang, bukan karena ukurannya kurang besar melainkan karena
           bentuknya tidak punya massa. Lambang An-Nur (128×126, nyaris
           bujur sangkar) memberi massa itu, dan pelat putih membuatnya
           terbaca sebagai ikon aplikasi — bentuk yang sudah dikenali orang
           sebagai "ini aplikasinya". Pelatnya juga menjamin lambangnya
           tetap jelas: isinya biru dan emas, yang akan lebur kalau
           ditempelkan langsung ke gradien biru. */
        .pembuka-lencana {
            width: 108px; height: 108px; display: grid; place-items: center;
            border-radius: 32px;
            background: linear-gradient(180deg, #FFFFFF 0%, #EFF4FF 100%);
            box-shadow:
                0 24px 50px -20px rgba(3, 14, 62, .78),
                0 0 0 10px rgba(255, 255, 255, .07),
                0 0 64px 12px rgba(255, 255, 255, .16),
                inset 0 0 0 1px rgba(255, 255, 255, .8);
            animation: muncul .68s cubic-bezier(.22,.61,.36,1) both;
        }
        .pembuka-lencana img { width: 78px; height: auto; display: block; }

        .pembuka-nama {
            /* clamp supaya kata sepanjang "Muballighpreneur" tetap utuh di
               layar 320px tanpa mengecilkan diri di layar lega. */
            margin: 20px 0 0; font-size: clamp(25px, 7.6vw, 33px);
            font-weight: 800; line-height: 1.12; letter-spacing: -.025em;
            text-shadow: 0 2px 20px rgba(4, 18, 80, .45);
            animation: naik .62s cubic-bezier(.22,.61,.36,1) .14s both;
        }
        .pembuka-ket {
            /* text-indent mengganjal balik jarak huruf: letter-spacing
               menambah ruang SETELAH huruf terakhir juga, jadi teks yang
               ditengahkan sebenarnya meleset .2em ke kiri. Tak terasa
               sendirian, sangat terasa ketika ditumpuk segaris dengan
               lencana dan batang denyut. */
            margin: 7px 0 0; font-size: 11px; font-weight: 600;
            letter-spacing: .2em; text-indent: .2em; text-transform: uppercase;
            color: rgba(255,255,255,.78);
            animation: naik .62s cubic-bezier(.22,.61,.36,1) .24s both;
        }
        @keyframes naik { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
        @keyframes muncul { from { opacity: 0; transform: translateY(16px) scale(.9); } to { opacity: 1; transform: none; } }

        /* Denyut: tanda bahwa sesuatu sedang berjalan. Panjangnya disamakan
           dengan waktu tampil terpendek (2,2 dtk), jadi ia selesai tepat saat
           layarnya pergi — bukan batang yang membeku di tengah lalu hilang. */
        .pembuka-nadi {
            /* Selebar lencana, persis. Dua lebar yang hampir sama (108 vs
               112) terbaca sebagai kurang rapi, bukan sebagai variasi. */
            position: relative; width: 108px; height: 3px; border-radius: 999px;
            background: rgba(255,255,255,.22); overflow: hidden;
        }
        .pembuka-nadi span {
            display: block; height: 100%; width: 100%; border-radius: 999px; background: #fff;
            transform-origin: left; animation: isi 2.2s cubic-bezier(.4,0,.2,1) both;
        }
        @keyframes isi { from { transform: scaleX(.04); } to { transform: scaleX(1); } }

        /* pointer-events dilepas SEKETIKA saat memudar, tidak menunggu
           elemennya dibuang: selama 420ms itu layar pembuka masih menutupi
           aplikasi, dan ketukan yang jatuh di atasnya akan hilang begitu
           saja. Pelajaran yang sudah dibayar aplikasi guru. */
        #pembuka.pembuka--pergi { opacity: 0; transform: scale(1.035); pointer-events: none; }

        @media (prefers-reduced-motion: reduce) {
            .pembuka-kilap { animation: none; opacity: .5; }
            .pembuka-lencana, .pembuka-nama, .pembuka-ket { animation: none; }
            .pembuka-nadi span { animation: none; }
            #pembuka { transition: opacity .3s linear; }
            #pembuka.pembuka--pergi { transform: none; }
        }
    </style>

    @vite(['resources/js/santri/main.js'])
</head>
<body>
    <div id="santri-app"></div>

    <div id="pembuka" role="status" aria-label="Memuat Muballighpreneur, An-Nur Smart System">
        <span class="pembuka-kilap" aria-hidden="true"></span>
        <div class="pembuka-isi" aria-hidden="true">
            <span class="pembuka-lencana">
                <img src="/logo.png" width="128" height="126" alt=""
                     decoding="sync" fetchpriority="high">
            </span>
            <p class="pembuka-nama">Muballighpreneur</p>
            <p class="pembuka-ket">An-Nur Smart System</p>
        </div>
        <span class="pembuka-nadi" aria-hidden="true"><span></span></span>
    </div>
</body>
</html>
