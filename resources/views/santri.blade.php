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

        .pembuka-isi { position: relative; display: grid; justify-items: center; gap: 14px; text-align: center; }

        .pembuka-logo {
            width: 208px; height: auto; display: block;
            opacity: .96;
            animation: naik .62s cubic-bezier(.22,.61,.36,1) both;
        }
        .pembuka-nama {
            margin: 0; font-size: 30px; font-weight: 800; line-height: 1.15; letter-spacing: -.02em;
            text-shadow: 0 2px 18px rgba(4,18,80,.4);
            animation: naik .62s cubic-bezier(.22,.61,.36,1) .12s both;
        }
        .pembuka-ket {
            margin: 0; font-size: 11px; font-weight: 600;
            letter-spacing: .18em; text-transform: uppercase; color: rgba(255,255,255,.76);
            animation: naik .62s cubic-bezier(.22,.61,.36,1) .22s both;
        }
        @keyframes naik { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }

        /* Denyut: tanda bahwa sesuatu sedang berjalan. Panjangnya disamakan
           dengan waktu tampil terpendek, jadi ia selesai tepat saat layarnya
           pergi — bukan batang yang membeku di tengah lalu hilang. */
        .pembuka-nadi {
            position: relative; width: 104px; height: 3px; border-radius: 999px;
            background: rgba(255,255,255,.22); overflow: hidden;
        }
        .pembuka-nadi span {
            display: block; height: 100%; width: 100%; border-radius: 999px; background: #fff;
            transform-origin: left; animation: isi 1.5s cubic-bezier(.4,0,.2,1) both;
        }
        @keyframes isi { from { transform: scaleX(.04); } to { transform: scaleX(1); } }

        /* pointer-events dilepas SEKETIKA saat memudar, tidak menunggu
           elemennya dibuang: selama 420ms itu layar pembuka masih menutupi
           aplikasi, dan ketukan yang jatuh di atasnya akan hilang begitu
           saja. Pelajaran yang sudah dibayar aplikasi guru. */
        #pembuka.pembuka--pergi { opacity: 0; transform: scale(1.035); pointer-events: none; }

        @media (prefers-reduced-motion: reduce) {
            .pembuka-kilap { animation: none; opacity: .5; }
            .pembuka-logo, .pembuka-nama, .pembuka-ket { animation: none; }
            .pembuka-nadi span { animation: none; }
            #pembuka { transition: opacity .3s linear; }
            #pembuka.pembuka--pergi { transform: none; }
        }
    </style>

    @vite(['resources/js/santri/main.js'])
</head>
<body>
    <div id="santri-app"></div>

    <div id="pembuka" role="status" aria-label="Memuat Santri Muballigh, An-Nur Smart System">
        <span class="pembuka-kilap" aria-hidden="true"></span>
        <div class="pembuka-isi" aria-hidden="true">
            <img class="pembuka-logo" src="/aset-santri/logo-pondok.png"
                 width="374" height="62" alt="" decoding="sync" fetchpriority="high">
            <p class="pembuka-nama">Santri Muballigh</p>
            <p class="pembuka-ket">An-Nur Smart System</p>
        </div>
        <span class="pembuka-nadi" aria-hidden="true"><span></span></span>
    </div>
</body>
</html>
