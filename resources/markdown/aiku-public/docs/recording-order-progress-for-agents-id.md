---
title: Mencatat kemajuan pesanan sebagai agen
summary: Untuk agen — tanggal yang Anda catat pada setiap pesanan ke pemasok (deposit paid, production started, production done, proposed ready date, handed over) dan nomor pesanan Anda sendiri, kapan dan di mana mencatatnya, apa yang dicatat oleh perusahaan pembeli sebagai gantinya, dan mengapa tanggal yang hilang tampak sebagai keterlambatan.
date: 2026-12-01
source_date: 2026-12-01
tags: procurement, agents, supply-chain
category: procurement
series: PO journey
order: 2
---

<aside class="tldr">
Untuk agen koordinasi. Perusahaan pembeli mengikuti setiap pesanan melalui delapan tahap: PO Launch (pesanan diluncurkan), Agreement (kesepakatan), Making It Happen (barang diproduksi), Ready to Roll (siap berangkat), Clean Hand Over (serah terima bersih), Homeward Bound (dalam perjalanan pulang), Counted & Costed (dihitung dan dihitung biayanya) dan Mission Complete (selesai). Tahap 1 sampai 5 adalah bagian pekerjaan Anda. Ia bisa melihat sendiri kapan barang dikirim dan kapan barang tiba, tetapi tidak bisa melihat apa yang terjadi di pihak pemasok. Bagian itu berasal dari Anda: pada setiap pesanan ke pemasok, Anda mencatat kapan deposit dibayar, kapan produksi dimulai, kapan produksi selesai, tanggal yang Anda perkirakan barang siap, dan hari Anda menyerahkan barang kepada agen pengiriman. Catat setiap tanggal pada hari kejadiannya. Sisi pembeli dijelaskan di <a href="/docs/reading-the-po-journey-board">reading the PO journey board</a> (bahasa Inggris).
</aside>

## Mengapa tanggal Anda penting

Setiap pesanan yang ditempatkan perusahaan pembeli melalui Anda menampilkan tahapnya di bagian atas halaman pesanan, dan juga sebagai satu baris di papan <b>PO journey</b> (perjalanan PO). Setiap tahap menunjukkan tanggalnya dan siapa yang mencatatnya. Ketika sebuah tahap melewati targetnya, tahap itu berubah merah di papan dan menunjukkan berapa hari keterlambatannya.

Tanpa tanggal dari Anda, perusahaan pembeli hanya melihat dua hal di sisi Anda: hari pesanan dikirim kepada Anda dan hari barang berangkat. Semua yang terjadi di antaranya tidak terlihat, dan sebuah keterlambatan tampak sama saja entah itu terjadi di pemasok, di pemeriksaan mutu, atau di serah terima. Dengan tanggal dari Anda, tahap-tahap itu menunjukkan persis di mana posisi sebuah pesanan, dan pemasok yang terlambat terlihat berminggu-minggu sebelum barang seharusnya dikirim.

Begitu Anda mencatat tanggal pertama pada sebuah pesanan, tanggal-tanggal berikutnya diharapkan. Jika target sebuah tahap terlewati dan Anda belum mencatatnya, tahap itu tampak terlambat, sekalipun pekerjaannya sudah selesai. Tanggal yang hilang tampak persis seperti keterlambatan.

## Tanggal yang Anda catat

| Tanggal | Dicatat saat | Di mana |
|---|---|---|
| <b>Deposit paid</b> (deposit dibayar) | Pemasok sudah menerima deposit. | <b>Pay deposit</b> di panel pembayaran pesanan, dengan jumlah dan rekening koran bank. Pembayaran pertama yang dicatat adalah deposit; yang dibayar sesudahnya adalah pelunasan. |
| <b>Production started</b> (produksi dimulai) | Pemasok mulai membuat barang. | Tombol <b>Production started</b> pada tahap di bagian atas pesanan. |
| <b>Production done</b> (produksi selesai) | Barang selesai dikerjakan di pemasok. Selesai berarti seluruh pesanan, bukan hanya batch pertama. | Tombol <b>Production done</b> pada tahap di bagian atas pesanan. |
| <b>Proposed ready date</b> (tanggal siap yang diusulkan) | Anda mengetahui kapan barang akan siap untuk serah terima. Tanggal yang Anda yakini. Pembeli yang menyetujuinya. | Bagian <b>Clean handover</b> pada halaman <b>Edit</b> pesanan. |
| <b>Handed over</b> (diserahkan) | Barang sampai di agen pengiriman. Seluruh pesanan, bukan hanya bagian pertamanya. Ini menyelesaikan tahap 5, Clean Hand Over. | Tombol <b>Handed over</b> pada tahap di bagian atas pesanan. Hanya jika Anda menyerahkan barang kepada agen pengiriman: lihat di bawah. |
| <b>Your order number</b> (nomor pesanan Anda) | Anda memiliki nomor sendiri untuk pesanan. | <b>Agent's order number</b> di halaman <b>Edit</b> pesanan. Nomor ini tampil di bawah PO submitted. |

## Clean Hand Over, tahap 5

Clean Hand Over adalah saat pekerjaan Anda pada sebuah pesanan selesai. Artinya ditetapkan untuk setiap agen:

- **Ready for the next container** (siap untuk kontainer berikutnya; Tiongkok, Indonesia). Tahap ini selesai dengan sendirinya begitu setiap barang dalam pesanan sudah masuk ke sebuah pengiriman. Tidak ada tombol <b>Handed over</b>: Anda mencatat barang dengan goods receipt (tanda terima barang), dan barang dikirim saat kontainernya diberangkatkan.
- **Sent to the shipping agent** (dikirim ke agen pengiriman; India, Nepal). Anda mencatat <b>Handed over</b> pada hari barang sampai di agen pengiriman.

Pengiriman yang sudah diberangkatkan selalu menyelesaikan tahap ini. Perusahaan pembeli juga dapat memberi sebuah tahap namanya sendiri untuk Anda, misalnya "Sent to forwarder": nama itu tampil di pesanan.

## Tahap berjalan berurutan

Tahap berjalan benar-benar berurutan, satu demi satu:

- **Selama pesanan berstatus Submitted** (dikirim), hanya tahap 2, Agreement, yang dapat diselesaikan: deposit dibayar, atau pesanan ditandai **No deposit needed** (tidak perlu deposit). Salah satunya menyepakati ketentuan dan pesanan tampil sebagai **Agreed** (disepakati). Sampai saat itu semua tombol berikutnya berwarna abu-abu, dan menunjuk tombol itu menjelaskan apa yang harus dilakukan lebih dulu.
- **Mulai dari Agreed**, hanya tombol tahap yang sedang dikerjakan pesanan, beserta tahap-tahap sebelumnya, yang aktif. Tahap berikutnya tetap abu-abu sampai tahap sebelumnya selesai, dan menunjuknya menyebutkan tahap yang harus diselesaikan lebih dulu.
- Langkah otomatis tidak pernah ditahan: goods receipt, daftar kontainer, pembayaran, dan kontainer yang diberangkatkan mencatat apa yang terjadi, apa pun tahapnya.

Catat setiap tanggal pada hari kejadiannya. Tanggal yang lebih dari satu hari di masa lalu, atau tanggal yang Anda hapus, akan meminta alasan dari Anda. Alasan itu disimpan di riwayat pesanan beserta nama Anda, sehingga pembeli dapat melihat mengapa.

## Saat sebuah langkah tidak terjadi

Pesanan tidak pernah tersangkut pada langkah yang tidak dikerjakan untuknya: setiap tahap punya tombol lewati. Melewati meminta alasan singkat, tampil pada tahap sebagai **Skipped** (dilewati) beserta siapa, kapan, dan mengapa, masuk ke riwayat pesanan, dan dapat dibatalkan.

- **QC skipped** (QC dilewati) adalah milik Anda: pada Ready to Roll, saat tidak ada pemeriksaan mutu untuk pesanan itu, sehingga Anda dapat mencatat **Handed over** tanpa menunggunya.
- Lewati lainnya milik perusahaan pembeli: **Sample skipped** (sampel dilewati), **Shipped direct** (barang tidak melalui gudang Anda), **Compliance skipped** (kepatuhan dilewati) dan **Handed over without checks** (diserahkan tanpa pemeriksaan).

## Apa yang dicatat oleh perusahaan pembeli

Ada tanggal-tanggal yang tidak bisa Anda masukkan sendiri, dan ini memang disengaja:

- **Sample approved** (sampel disetujui). Pembeli menyetujui sampel. Hanya untuk produk baru; pesanan ulang tidak memiliki sampel.
- **Approved ready date** (tanggal siap yang disetujui). Pembeli menyetujui tanggal yang Anda usulkan. Sejak saat itu tanggalnya terkunci, dan tanggal itu menetapkan target: pemeriksaan mutu jatuh tempo pada hari itu, dan serah terima bersih dalam tujuh hari sesudahnya.
- **QC passed** (QC lulus). Pembeli mengonfirmasinya, biasanya berdasarkan bukti mutu dari Anda. Persetujuan QC melepaskan pembayaran pelunasan: sebelum itu, membayar pelunasan akan meminta alasan. Jika tidak ada pemeriksaan mutu, Anda menandai **QC skipped** sebagai gantinya, beserta alasannya.
- **Compliance pack complete** (paket kepatuhan lengkap).

<a href="/docs/your-clean-handover-score-id">Skor Serah Terima Bersih</a> Anda dihitung dari tanggal-tanggal ini dan dari tanggal serah terima yang Anda catat. Tanggal serah terima adalah bagian yang Anda catat sendiri, jadi catatlah hari barang benar-benar sampai di agen pengiriman. Pembeli melihat siapa yang mencatatnya dan kapan, dapat memeriksanya terhadap tanda terima agen pengiriman, dan dapat mengoreksinya; koreksi disimpan di riwayat pesanan beserta alasannya.

## Biaya per unit Anda pada setiap baris

Selama pesanan berstatus dikirim atau dikonfirmasi, Anda dapat mengetik **Your unit expense** (biaya per unit) Anda sendiri pada setiap baris, di tab **Items** (daftar barang) pada pesanan. Biaya ini per unit dan dalam mata uang pesanan. Biaya sebuah baris adalah biaya per unit Anda dikalikan jumlah yang dipesan, dan **Agent expenses** (biaya agen) pada pesanan adalah jumlah dari seluruh barisnya.

- Baris yang tidak Anda isi memakai perkiraan perusahaan pembeli untuk produk tersebut.
- Kosongkan kolomnya untuk kembali ke perkiraan itu.
- Baris baru untuk item yang sama pada pesanan Anda berikutnya, dengan mata uang yang sama, dimulai dengan nilai yang Anda pakai terakhir kali, jadi Anda hanya mengubah yang berubah.
- Perusahaan pembeli melihat nilai Anda pada baris, tetapi tidak dapat mengubahnya.

Ini hanya perkiraan untuk anggaran. Tidak dibayarkan kepada pemasok, tidak termasuk dalam total pesanan, dan tidak dipakai untuk menghitung biaya stok.

## Saat pemasok mengubah harga

Jika pemasok meminta harga baru sebelum Anda mengonfirmasi pesanan, jangan konfirmasi dengan harga lama. Buka pesanan, cari produknya di <b>Items</b> (daftar barang), lalu klik <b>Supplier changed the price</b> (pemasok mengubah harga) pada barisnya. Isi harga yang diminta pemasok, per karton seperti yang tampil, dan catatan singkat jika perlu, lalu klik <b>Ask the organisation</b> (tanya perusahaan pembeli).

Perusahaan pembeli mendapat pemberitahuan dan menjawab di baris itu: menerima harga baru, mempertahankan harga lama, atau menetapkan harga lain. Anda juga mendapat pemberitahuan tentang jawabannya. Selama belum semua pertanyaan harga di pesanan dijawab, tombol <b>Confirm</b> (konfirmasi) tetap abu-abu. Jika perusahaan pembeli mempertahankan harga lama dan pemasok tidak mau menjual dengan harga itu, batalkan baris tersebut sebelum mengonfirmasi.

## Saat pemasok mengubah jumlah

Jika pemasok tidak dapat memasok jumlah yang dipesan, atau hanya menjual dalam lot yang lebih besar, tanyakan dulu kepada perusahaan pembeli sebelum Anda mengonfirmasi. Buka pesanan, cari produknya di <b>Items</b> (daftar barang), lalu klik <b>Ask for another quantity</b> (minta jumlah lain) di bawah jumlahnya. Isi jumlahnya, pada tingkat yang ditampilkan tab Items (karton, SKO atau unit), dan catatan singkat jika perlu, lalu klik <b>Ask the organisation</b> (tanya perusahaan pembeli).

Perusahaan pembeli mendapat pemberitahuan dan menjawab di baris itu: menerima jumlah baru atau mempertahankan jumlah lama. Anda juga mendapat pemberitahuan tentang jawabannya. Selama belum semua pertanyaan jumlah di pesanan dijawab, pesanan tidak dapat dikonfirmasi.

## Saat pemasok tidak dapat membuat suatu produk

Jika pemasok tidak dapat membuat suatu produk di pesanan, berikan produk itu ke pemasok Anda yang lain alih-alih membatalkannya. Buka pesanan, cari produknya di <b>Items</b> (daftar barang), lalu klik <b>Move</b> (pindahkan) di barisnya. Pilih pemasoknya dan berapa unit yang dipindahkan: semuanya, atau sebagian saja dan sisanya tetap di pemasok ini.

Jika pemasok itu belum menjual SKO ini, dialog menampilkan kode, nama, biaya per unit dan unit per karton untuk produk barunya, diisi dari produk yang sekarang. Periksa, perbaiki biayanya, lalu klik <b>Move</b>: produk dibuat untuk SKO yang sama.

Unit-unit itu masuk ke pesanan pemasok tersebut dengan status yang sama, atau ke pesanan baru jika belum ada, dengan harga yang disepakati perusahaan pembeli. Jika biaya pemasok baru berbeda, perusahaan pembeli mendapat pertanyaan harga seperti dijelaskan di atas dan menjawabnya di pesanan baru. Perusahaan pembeli mendapat pemberitahuan tentang pemindahan ini, dan kedua baris menunjukkan dari mana unit itu berasal atau ke mana dipindahkan.

Anda hanya dapat memindahkan baris selama baris itu masih bisa dibatalkan: sebelum produksi dimulai dan sebelum masuk ke pengiriman stok. Jika di pesanan asal tidak tersisa apa pun, pesanan itu dibatalkan, kecuali sudah dibayar deposit: maka pesanan tetap terbuka agar deposit dapat ditarik kembali.

Jika pesanan dibatalkan karena kesalahan, atau perusahaan pembeli ternyata tetap menginginkannya, buka pesanan itu lalu klik **Undo cancel**. Pesanan kembali ke status sebelumnya, lengkap dengan baris, jumlah, dan biayanya. Berikan alasan dan konfirmasikan bahwa perusahaan pembeli dan pemasok tahu pesanan itu berjalan kembali. Jika produk yang sama ada di pesanan yang dibuat setelah pembatalan, dialog menampilkannya lebih dulu agar tidak dipesan dua kali. Pesanan yang dibatalkan karena barisnya dipindahkan ke pemasok lain, atau karena menjadi kosong, tidak dapat dikembalikan.

## Saat Anda mencatat pembayaran atau file yang salah

Pembayaran yang dicatat pada pesanan yang salah dihapus, lalu dicatat lagi pada pesanan yang benar. Jika Anda membayar pemasok dari buku besar Anda, klik ikon tempat sampah di samping pembayaran pada <b>Supplier payments</b> di pesanan, atau pada barisnya di buku besar, lalu isi alasannya. Tanggal pembayaran pesanan dihitung ulang, tetapi pesanan tetap <b>Agreed</b>. Ikon itu tidak muncul selama ada permintaan uang untuk pembayaran tersebut.

Jika proforma salah, klik <b>x</b> di sampingnya pada <b>Supplier proforma</b>, isi alasannya, lalu unggah yang benar. Di <b>Attachments</b> Anda juga dapat menghapus rekening koran jika tidak ada lagi pembayaran pada pesanan yang memakainya. File ini dapat dihapus selama pesanan masih terbuka; file lainnya dihapus oleh perusahaan pembeli.

Alasannya disimpan di riwayat pesanan beserta nama Anda, dan pembeli pesanan itu diberi tahu.

## Kebiasaan baik

- **Catat pada hari itu juga.** Lima detik pada hari kejadian menghindarkan perdebatan soal tahap merah di kemudian hari, dan alasan yang harus diketik.
- **Usulkan tanggal siap yang Anda yakini.** Tanggal realistis yang Anda penuhi lebih baik daripada tanggal optimistis yang Anda lewatkan.
- **Beri tahu pembeli lebih awal** saat sebuah tanggal akan mundur. Tanggal baru yang disepakati tepat waktu membuat pesanan tetap pada jalurnya; tanggal yang mundur tanpa persetujuan siapa pun akan tampak sebagai keterlambatan.

<aside class="wayfinder">
<b>Di mana mengekliknya di aiku</b><br>
Masuk → <b>Purchase Orders</b> (Pesanan Pembelian) → buka pesanan. Setiap pesanan pembelian ditujukan kepada salah satu pemasok Anda. Tahap-tahapnya ada di bagian atas halaman: gunakan tombol <b>Production started</b>, <b>Production done</b>, <b>QC skipped</b> dan, jika Anda menyerahkan barang kepada agen pengiriman, <b>Handed over</b> di sana. Tombol abu-abu milik tahap berikutnya: tunjuk untuk melihat apa yang harus dilakukan lebih dulu. Deposit dicatat dengan <b>Pay deposit</b> di panel pembayaran. Lalu buka <b>Edit</b>: <b>Proposed ready date</b> dan <b>Agent's order number</b> ada di bagian <b>Clean handover</b>.
</aside>

<aside class="wayfinder">
<b>Izin yang Anda perlukan</b><br>
Akun masuk untuk organisasi agen Anda. Anda hanya dapat menandai tahap milik Anda sendiri, pada pesanan Anda sendiri: produksi dimulai, produksi selesai dan diserahkan pada tahap, QC skipped, deposit sebagai pembayaran, serta tanggal siap yang diusulkan dan nomor pesanan Anda di halaman edit. Persetujuan sampel, tanggal siap yang disetujui, QC, dan kepatuhan tidak terbuka bagi Anda, karena dicatat oleh perusahaan pembeli.
</aside>
