/* OROLADO Partenaires — 2026-12-01 (propriétaire) : le MANAGER gagne 10 % de ce que GAGNENT ses partenaires (au même moment, pas à leurs
   retraits), liens manager (5 au plus), calculateur par jour / par mois. 12 langues. Chargé en dernier : remplace les anciens textes. */
(function (P) {
  var add = function (l, o) { P[l] = P[l] || {}; for (var k in o) P[l][k] = o[k]; };
  add('fr', {
    hA_sub: 'Trading, casino, paris sportifs et matchs virtuels. Retirez vos gains chaque jour, dès 10 $.', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'de ce que gagnent vos partenaires, à vie, payé en plus',
    mgS1: 'Copiez votre lien manager, ou créez-en un par thème dans « Mes liens ».',
    mgS4: 'Chaque fois qu’ils gagnent, vous gagnez {p} en plus, au même moment, payé par OROLADO. Rien n’est enlevé à leurs gains.',
    mgEx1: 'Ils gagnent {a}', mgEx2: 'Ils gagnent {a}', mgEx3: 'Ils gagnent {a}',
    mgNote: 'Vous gagnez en même temps que vos partenaires, qu’ils retirent ou non. Comme pour eux, chaque gain devient disponible après 24 h.',
    mgCalcS: 'Combien vous pouvez gagner en tant que manager, par jour et par mois.',
    mgCalcE: 'Ce que chacun gagne par jour', mgCalcR: 'Vos gains de manager', mgCalcD: 'Par jour', mgCalcM: 'Par mois', mgCalcY: 'Sur 12 mois',
    mgR1: 'Vous touchez {p} de tout ce que gagnent les partenaires inscrits avec votre lien, sans limite de temps.',
    teamSub: 'Invitez d’autres partenaires. Vous gagnez {p} de tout ce qu’ils gagnent, au même moment, payé en plus par OROLADO. Rien n’est enlevé à vos partenaires.',
    r7: 'Invitez des partenaires avec votre lien manager. Vous touchez {q} de ce qu’ils gagnent, en plus. Vous ne pouvez pas vous inviter vous-même.',
    teamPaid: 'Gagné', mgLinks: 'Mes liens',
    mgLinksS: 'Créez jusqu’à 5 liens manager, un par thème (Facebook, WhatsApp, YouTube…). Ils mènent tous à vous.',
    mgLinkName: 'Nom du lien (ex. Facebook)', mgLinkMax: 'Vous avez vos 5 liens. Supprimez-en un pour en créer un autre.',
    lkErr_mgrmax: 'Vous avez vos 5 liens. Supprimez-en un pour en créer un autre.'
  });
  add('en', {
    hA_sub: 'Trading, casino, sports betting and virtual matches. Withdraw your earnings every day, from $10.', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'of what your partners earn, for life, paid on top',
    mgS1: 'Copy your manager link, or create one per theme in “My links”.',
    mgS4: 'Every time they earn, you earn {p} on top, at the same moment, paid by OROLADO. Nothing is taken from their earnings.',
    mgEx1: 'They earn {a}', mgEx2: 'They earn {a}', mgEx3: 'They earn {a}',
    mgNote: 'You earn at the same time as your partners, whether they withdraw or not. Like theirs, each gain becomes available after 24 h.',
    mgCalcS: 'How much you can earn as a manager, per day and per month.',
    mgCalcE: 'What each one earns per day', mgCalcR: 'Your manager earnings', mgCalcD: 'Per day', mgCalcM: 'Per month', mgCalcY: 'Over 12 months',
    mgR1: 'You earn {p} of everything the partners who signed up with your link earn, with no time limit.',
    teamSub: 'Invite other partners. You earn {p} of everything they earn, at the same moment, paid on top by OROLADO. Nothing is taken from your partners.',
    r7: 'Invite partners with your manager link. You earn {q} of what they earn, on top. You cannot invite yourself.',
    teamPaid: 'Earned', mgLinks: 'My links',
    mgLinksS: 'Create up to 5 manager links, one per theme (Facebook, WhatsApp, YouTube…). They all lead to you.',
    mgLinkName: 'Link name (e.g. Facebook)', mgLinkMax: 'You have your 5 links. Delete one to create another.',
    lkErr_mgrmax: 'You have your 5 links. Delete one to create another.'
  });
  add('es', {
    hA_sub: 'Trading, casino, apuestas deportivas y partidos virtuales. Retira tus ganancias cada día, desde 10 $.', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'de lo que ganan tus socios, de por vida, pagado aparte',
    mgS1: 'Copia tu enlace de manager, o crea uno por tema en «Mis enlaces».',
    mgS4: 'Cada vez que ellos ganan, tú ganas un {p} adicional, en el mismo momento, pagado por OROLADO. No se les quita nada.',
    mgEx1: 'Ganan {a}', mgEx2: 'Ganan {a}', mgEx3: 'Ganan {a}',
    mgNote: 'Ganas al mismo tiempo que tus socios, retiren o no. Como las suyas, cada ganancia está disponible tras 24 h.',
    mgCalcS: 'Cuánto puedes ganar como manager, por día y por mes.',
    mgCalcE: 'Lo que gana cada uno por día', mgCalcR: 'Tus ganancias de manager', mgCalcD: 'Por día', mgCalcM: 'Por mes', mgCalcY: 'En 12 meses',
    mgR1: 'Recibes el {p} de todo lo que ganan los socios registrados con tu enlace, sin límite de tiempo.',
    teamSub: 'Invita a otros socios. Ganas el {p} de todo lo que ellos ganan, en el mismo momento, pagado aparte por OROLADO. No se les quita nada.',
    r7: 'Invita socios con tu enlace de manager. Ganas el {q} de lo que ellos ganan, además. No puedes invitarte a ti mismo.',
    teamPaid: 'Ganado', mgLinks: 'Mis enlaces',
    mgLinksS: 'Crea hasta 5 enlaces de manager, uno por tema (Facebook, WhatsApp, YouTube…). Todos llevan a ti.',
    mgLinkName: 'Nombre del enlace (ej. Facebook)', mgLinkMax: 'Ya tienes tus 5 enlaces. Borra uno para crear otro.',
    lkErr_mgrmax: 'Ya tienes tus 5 enlaces. Borra uno para crear otro.'
  });
  add('pt', {
    hA_sub: 'Trading, cassino, apostas esportivas e partidas virtuais. Saque seus ganhos todos os dias, a partir de 10 $.', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'do que seus parceiros ganham, para sempre, pago à parte',
    mgS1: 'Copie seu link de manager, ou crie um por tema em «Meus links».',
    mgS4: 'Cada vez que eles ganham, você ganha {p} a mais, no mesmo momento, pago pela OROLADO. Nada é tirado dos ganhos deles.',
    mgEx1: 'Eles ganham {a}', mgEx2: 'Eles ganham {a}', mgEx3: 'Eles ganham {a}',
    mgNote: 'Você ganha ao mesmo tempo que seus parceiros, sacando eles ou não. Como os deles, cada ganho fica disponível após 24 h.',
    mgCalcS: 'Quanto você pode ganhar como manager, por dia e por mês.',
    mgCalcE: 'Quanto cada um ganha por dia', mgCalcR: 'Seus ganhos de manager', mgCalcD: 'Por dia', mgCalcM: 'Por mês', mgCalcY: 'Em 12 meses',
    mgR1: 'Você recebe {p} de tudo o que ganham os parceiros cadastrados com seu link, sem limite de tempo.',
    teamSub: 'Convide outros parceiros. Você ganha {p} de tudo o que eles ganham, no mesmo momento, pago à parte pela OROLADO. Nada é tirado dos seus parceiros.',
    r7: 'Convide parceiros com seu link de manager. Você recebe {q} do que eles ganham, a mais. Você não pode convidar a si mesmo.',
    teamPaid: 'Ganho', mgLinks: 'Meus links',
    mgLinksS: 'Crie até 5 links de manager, um por tema (Facebook, WhatsApp, YouTube…). Todos levam até você.',
    mgLinkName: 'Nome do link (ex. Facebook)', mgLinkMax: 'Você já tem seus 5 links. Apague um para criar outro.',
    lkErr_mgrmax: 'Você já tem seus 5 links. Apague um para criar outro.'
  });
  add('ar', {
    hA_sub: 'تداول، كازينو، مراهنات رياضية ومباريات افتراضية. اسحب أرباحك كل يوم، ابتداءً من 10 $.', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'مما يكسبه شركاؤك، مدى الحياة، تُدفع إضافةً',
    mgS1: 'انسخ رابط المدير، أو أنشئ رابطًا لكل موضوع في «روابطي».',
    mgS4: 'في كل مرة يكسبون فيها، تكسب {p} إضافية في اللحظة نفسها، تدفعها OROLADO. لا يُقتطع شيء من أرباحهم.',
    mgEx1: 'يكسبون {a}', mgEx2: 'يكسبون {a}', mgEx3: 'يكسبون {a}',
    mgNote: 'تكسب في الوقت نفسه مع شركائك، سواء سحبوا أم لا. ومثل أرباحهم، يصبح كل ربح متاحًا بعد 24 ساعة.',
    mgCalcS: 'كم يمكنك أن تكسب كمدير، في اليوم وفي الشهر.',
    mgCalcE: 'ما يكسبه كل واحد في اليوم', mgCalcR: 'أرباحك كمدير', mgCalcD: 'في اليوم', mgCalcM: 'في الشهر', mgCalcY: 'خلال 12 شهرًا',
    mgR1: 'تحصل على {p} من كل ما يكسبه الشركاء المسجّلون برابطك، بلا حدّ زمني.',
    teamSub: 'ادعُ شركاء آخرين. تكسب {p} من كل ما يكسبونه، في اللحظة نفسها، تدفعها OROLADO إضافةً. لا يُقتطع شيء من شركائك.',
    r7: 'ادعُ شركاء برابط المدير. تحصل على {q} مما يكسبونه، إضافةً. لا يمكنك دعوة نفسك.',
    teamPaid: 'المكسوب', mgLinks: 'روابطي',
    mgLinksS: 'أنشئ حتى 5 روابط مدير، رابطًا لكل موضوع (فيسبوك، واتساب، يوتيوب…). كلها تقود إليك.',
    mgLinkName: 'اسم الرابط (مثال: فيسبوك)', mgLinkMax: 'لديك روابطك الخمسة. احذف واحدًا لإنشاء آخر.',
    lkErr_mgrmax: 'لديك روابطك الخمسة. احذف واحدًا لإنشاء آخر.'
  });
  add('tr', {
    hA_sub: 'Trading, casino, spor bahisleri ve sanal maçlar. Kazançlarını her gün çek, 10 $’dan itibaren.', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'ortaklarının kazandığının, ömür boyu, ek olarak ödenir',
    mgS1: 'Yönetici bağlantını kopyala ya da «Bağlantılarım» içinde her konu için bir tane oluştur.',
    mgS4: 'Onlar her kazandığında sen de aynı anda {p} fazladan kazanırsın, OROLADO öder. Kazançlarından hiçbir şey alınmaz.',
    mgEx1: '{a} kazanırlar', mgEx2: '{a} kazanırlar', mgEx3: '{a} kazanırlar',
    mgNote: 'Ortaklarınla aynı anda kazanırsın, çekseler de çekmeseler de. Onlarınki gibi her kazanç 24 saat sonra kullanılabilir olur.',
    mgCalcS: 'Yönetici olarak günde ve ayda ne kadar kazanabilirsin.',
    mgCalcE: 'Her birinin günlük kazancı', mgCalcR: 'Yönetici kazancın', mgCalcD: 'Günlük', mgCalcM: 'Aylık', mgCalcY: '12 ayda',
    mgR1: 'Bağlantınla kayıt olan ortakların kazandığı her şeyin {p} kadarını, süre sınırı olmadan alırsın.',
    teamSub: 'Başka ortaklar davet et. Kazandıkları her şeyin {p} kadarını aynı anda kazanırsın, ek olarak OROLADO öder. Ortaklarından hiçbir şey alınmaz.',
    r7: 'Yönetici bağlantınla ortak davet et. Kazandıklarının {q} kadarını ek olarak alırsın. Kendini davet edemezsin.',
    teamPaid: 'Kazanılan', mgLinks: 'Bağlantılarım',
    mgLinksS: 'Her konu için bir tane olmak üzere 5 yönetici bağlantısına kadar oluştur (Facebook, WhatsApp, YouTube…). Hepsi sana çıkar.',
    mgLinkName: 'Bağlantı adı (ör. Facebook)', mgLinkMax: '5 bağlantın var. Yenisini oluşturmak için birini sil.',
    lkErr_mgrmax: '5 bağlantın var. Yenisini oluşturmak için birini sil.'
  });
  add('vi', {
    hA_sub: 'Giao dịch, casino, cá cược thể thao và trận đấu ảo. Rút thu nhập mỗi ngày, từ 10 $.', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'trên số tiền đối tác của bạn kiếm được, trọn đời, trả thêm',
    mgS1: 'Sao chép liên kết quản lý, hoặc tạo một liên kết cho mỗi chủ đề trong «Liên kết của tôi».',
    mgS4: 'Mỗi khi họ kiếm được, bạn kiếm thêm {p} ngay lúc đó, do OROLADO trả. Không trừ gì vào thu nhập của họ.',
    mgEx1: 'Họ kiếm {a}', mgEx2: 'Họ kiếm {a}', mgEx3: 'Họ kiếm {a}',
    mgNote: 'Bạn kiếm cùng lúc với đối tác, dù họ rút tiền hay không. Giống như họ, mỗi khoản có thể dùng sau 24 giờ.',
    mgCalcS: 'Bạn có thể kiếm bao nhiêu khi làm quản lý, theo ngày và theo tháng.',
    mgCalcE: 'Mỗi người kiếm mỗi ngày', mgCalcR: 'Thu nhập quản lý của bạn', mgCalcD: 'Mỗi ngày', mgCalcM: 'Mỗi tháng', mgCalcY: 'Trong 12 tháng',
    mgR1: 'Bạn nhận {p} trên mọi khoản mà các đối tác đăng ký bằng liên kết của bạn kiếm được, không giới hạn thời gian.',
    teamSub: 'Mời đối tác khác. Bạn kiếm {p} trên mọi khoản họ kiếm được, ngay lúc đó, OROLADO trả thêm. Không trừ gì của đối tác.',
    r7: 'Mời đối tác bằng liên kết quản lý. Bạn nhận thêm {q} trên số họ kiếm được. Bạn không thể tự mời mình.',
    teamPaid: 'Đã kiếm', mgLinks: 'Liên kết của tôi',
    mgLinksS: 'Tạo tối đa 5 liên kết quản lý, mỗi chủ đề một liên kết (Facebook, WhatsApp, YouTube…). Tất cả đều dẫn về bạn.',
    mgLinkName: 'Tên liên kết (vd. Facebook)', mgLinkMax: 'Bạn đã có đủ 5 liên kết. Xóa một liên kết để tạo cái khác.',
    lkErr_mgrmax: 'Bạn đã có đủ 5 liên kết. Xóa một liên kết để tạo cái khác.'
  });
  add('id', {
    hA_sub: 'Trading, kasino, taruhan olahraga, dan pertandingan virtual. Tarik penghasilan Anda setiap hari, mulai 10 $.', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'dari penghasilan mitra Anda, seumur hidup, dibayar tambahan',
    mgS1: 'Salin tautan manajer Anda, atau buat satu per tema di «Tautan saya».',
    mgS4: 'Setiap kali mereka menghasilkan, Anda mendapat {p} tambahan pada saat yang sama, dibayar OROLADO. Penghasilan mereka tidak dipotong.',
    mgEx1: 'Mereka menghasilkan {a}', mgEx2: 'Mereka menghasilkan {a}', mgEx3: 'Mereka menghasilkan {a}',
    mgNote: 'Anda menghasilkan bersamaan dengan mitra Anda, baik mereka menarik dana atau tidak. Seperti milik mereka, setiap hasil tersedia setelah 24 jam.',
    mgCalcS: 'Berapa yang bisa Anda hasilkan sebagai manajer, per hari dan per bulan.',
    mgCalcE: 'Penghasilan tiap mitra per hari', mgCalcR: 'Penghasilan manajer Anda', mgCalcD: 'Per hari', mgCalcM: 'Per bulan', mgCalcY: 'Dalam 12 bulan',
    mgR1: 'Anda mendapat {p} dari semua penghasilan mitra yang mendaftar lewat tautan Anda, tanpa batas waktu.',
    teamSub: 'Undang mitra lain. Anda mendapat {p} dari semua penghasilan mereka, pada saat yang sama, dibayar tambahan oleh OROLADO. Mitra Anda tidak dipotong.',
    r7: 'Undang mitra dengan tautan manajer Anda. Anda mendapat tambahan {q} dari penghasilan mereka. Anda tidak bisa mengundang diri sendiri.',
    teamPaid: 'Dihasilkan', mgLinks: 'Tautan saya',
    mgLinksS: 'Buat hingga 5 tautan manajer, satu per tema (Facebook, WhatsApp, YouTube…). Semuanya mengarah ke Anda.',
    mgLinkName: 'Nama tautan (mis. Facebook)', mgLinkMax: 'Anda sudah punya 5 tautan. Hapus satu untuk membuat yang lain.',
    lkErr_mgrmax: 'Anda sudah punya 5 tautan. Hapus satu untuk membuat yang lain.'
  });
  add('ru', {
    hA_sub: 'Трейдинг, казино, ставки на спорт и виртуальные матчи. Выводите доход каждый день, от 10 $.', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'от заработка ваших партнёров, навсегда, сверху',
    mgS1: 'Скопируйте ссылку менеджера или создайте отдельную для каждой темы в «Мои ссылки».',
    mgS4: 'Каждый раз, когда они зарабатывают, вы в тот же момент получаете {p} сверху, их платит OROLADO. У партнёров ничего не забирается.',
    mgEx1: 'Они зарабатывают {a}', mgEx2: 'Они зарабатывают {a}', mgEx3: 'Они зарабатывают {a}',
    mgNote: 'Вы зарабатываете одновременно с партнёрами, выводят они деньги или нет. Как и у них, каждый доход становится доступен через 24 ч.',
    mgCalcS: 'Сколько вы можете заработать как менеджер, в день и в месяц.',
    mgCalcE: 'Заработок каждого в день', mgCalcR: 'Ваш доход менеджера', mgCalcD: 'В день', mgCalcM: 'В месяц', mgCalcY: 'За 12 месяцев',
    mgR1: 'Вы получаете {p} от всего, что зарабатывают партнёры, зарегистрированные по вашей ссылке, без ограничения по времени.',
    teamSub: 'Приглашайте других партнёров. Вы получаете {p} от всего, что они зарабатывают, в тот же момент, OROLADO платит сверху. У партнёров ничего не забирается.',
    r7: 'Приглашайте партнёров по ссылке менеджера. Вы получаете {q} от их заработка, сверху. Нельзя пригласить самого себя.',
    teamPaid: 'Заработано', mgLinks: 'Мои ссылки',
    mgLinksS: 'Создайте до 5 ссылок менеджера, по одной на тему (Facebook, WhatsApp, YouTube…). Все они ведут к вам.',
    mgLinkName: 'Название ссылки (напр. Facebook)', mgLinkMax: 'У вас уже 5 ссылок. Удалите одну, чтобы создать новую.',
    lkErr_mgrmax: 'У вас уже 5 ссылок. Удалите одну, чтобы создать новую.'
  });
  add('de', {
    hA_sub: 'Trading, Casino, Sportwetten und virtuelle Spiele. Lassen Sie sich Ihre Einnahmen täglich auszahlen, ab 10 $.', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'von dem, was Ihre Partner verdienen, lebenslang, zusätzlich bezahlt',
    mgS1: 'Kopieren Sie Ihren Manager-Link oder erstellen Sie einen pro Thema unter „Meine Links“.',
    mgS4: 'Jedes Mal, wenn sie verdienen, verdienen Sie im selben Moment {p} zusätzlich, bezahlt von OROLADO. Von ihren Einnahmen wird nichts abgezogen.',
    mgEx1: 'Sie verdienen {a}', mgEx2: 'Sie verdienen {a}', mgEx3: 'Sie verdienen {a}',
    mgNote: 'Sie verdienen gleichzeitig mit Ihren Partnern, ob sie auszahlen oder nicht. Wie bei ihnen ist jeder Gewinn nach 24 Std. verfügbar.',
    mgCalcS: 'Wie viel Sie als Manager verdienen können, pro Tag und pro Monat.',
    mgCalcE: 'Was jeder pro Tag verdient', mgCalcR: 'Ihre Manager-Einnahmen', mgCalcD: 'Pro Tag', mgCalcM: 'Pro Monat', mgCalcY: 'In 12 Monaten',
    mgR1: 'Sie erhalten {p} von allem, was die mit Ihrem Link registrierten Partner verdienen, ohne Zeitlimit.',
    teamSub: 'Laden Sie andere Partner ein. Sie verdienen {p} von allem, was sie verdienen, im selben Moment, zusätzlich bezahlt von OROLADO. Ihren Partnern wird nichts abgezogen.',
    r7: 'Laden Sie Partner mit Ihrem Manager-Link ein. Sie erhalten zusätzlich {q} von ihren Einnahmen. Sie können sich nicht selbst einladen.',
    teamPaid: 'Verdient', mgLinks: 'Meine Links',
    mgLinksS: 'Erstellen Sie bis zu 5 Manager-Links, einen pro Thema (Facebook, WhatsApp, YouTube…). Alle führen zu Ihnen.',
    mgLinkName: 'Linkname (z. B. Facebook)', mgLinkMax: 'Sie haben Ihre 5 Links. Löschen Sie einen, um einen neuen zu erstellen.',
    lkErr_mgrmax: 'Sie haben Ihre 5 Links. Löschen Sie einen, um einen neuen zu erstellen.'
  });
  add('hi', {
    hA_sub: 'ट्रेडिंग, कैसीनो, स्पोर्ट्स बेटिंग और वर्चुअल मैच। अपनी कमाई हर दिन निकालें, 10 $ से।', // 2026-12-03 (propriétaire, choix A)
    mgPctS: 'आपके पार्टनर जो कमाते हैं उसका, जीवन भर, अलग से भुगतान',
    mgS1: 'अपना मैनेजर लिंक कॉपी करें, या «मेरे लिंक» में हर विषय के लिए एक लिंक बनाएँ।',
    mgS4: 'जब भी वे कमाते हैं, आप उसी समय {p} अतिरिक्त कमाते हैं, जिसका भुगतान OROLADO करता है। उनकी कमाई से कुछ नहीं कटता।',
    mgEx1: 'वे {a} कमाते हैं', mgEx2: 'वे {a} कमाते हैं', mgEx3: 'वे {a} कमाते हैं',
    mgNote: 'आप अपने पार्टनरों के साथ-साथ कमाते हैं, चाहे वे निकासी करें या नहीं। उनकी तरह, हर कमाई 24 घंटे बाद उपलब्ध होती है।',
    mgCalcS: 'मैनेजर के रूप में आप प्रति दिन और प्रति माह कितना कमा सकते हैं।',
    mgCalcE: 'हर एक की प्रति दिन कमाई', mgCalcR: 'आपकी मैनेजर कमाई', mgCalcD: 'प्रति दिन', mgCalcM: 'प्रति माह', mgCalcY: '12 महीनों में',
    mgR1: 'आपके लिंक से जुड़े पार्टनर जो कुछ भी कमाते हैं, उसका {p} आपको मिलता है, बिना समय सीमा के।',
    teamSub: 'दूसरे पार्टनरों को आमंत्रित करें। वे जो कुछ कमाते हैं, उसका {p} आप उसी समय कमाते हैं, OROLADO अलग से देता है। आपके पार्टनरों से कुछ नहीं कटता।',
    r7: 'अपने मैनेजर लिंक से पार्टनर आमंत्रित करें। उनकी कमाई का {q} आपको अतिरिक्त मिलता है। आप खुद को आमंत्रित नहीं कर सकते।',
    teamPaid: 'कमाया', mgLinks: 'मेरे लिंक',
    mgLinksS: 'हर विषय के लिए एक, अधिकतम 5 मैनेजर लिंक बनाएँ (Facebook, WhatsApp, YouTube…)। सभी आप तक ले जाते हैं।',
    mgLinkName: 'लिंक का नाम (जैसे Facebook)', mgLinkMax: 'आपके 5 लिंक पूरे हैं। नया बनाने के लिए एक हटाएँ।',
    lkErr_mgrmax: 'आपके 5 लिंक पूरे हैं। नया बनाने के लिए एक हटाएँ।'
  });
  add('zh', {
    hA_sub: '交易、赌场、体育投注和虚拟比赛。每天都能提取您的收益，10 $ 起即可提现。', // 2026-12-03 (propriétaire, choix A)
    mgPctS: '你的合作伙伴收益的提成，终身有效，额外支付',
    mgS1: '复制你的经理链接，或在「我的链接」中为每个主题创建一个。',
    mgS4: '他们每次获得收益，你都会在同一时间额外获得 {p}，由 OROLADO 支付。他们的收益分文不减。',
    mgEx1: '他们赚 {a}', mgEx2: '他们赚 {a}', mgEx3: '他们赚 {a}',
    mgNote: '无论合作伙伴是否提现，你都与他们同时获得收益。与他们一样，每笔收益在 24 小时后可用。',
    mgCalcS: '作为经理，你每天和每月可以赚多少。',
    mgCalcE: '每人每天的收益', mgCalcR: '你的经理收益', mgCalcD: '每天', mgCalcM: '每月', mgCalcY: '12 个月',
    mgR1: '通过你的链接注册的合作伙伴所获全部收益，你都能获得 {p}，没有时间限制。',
    teamSub: '邀请其他合作伙伴。他们的全部收益你都能同时获得 {p}，由 OROLADO 额外支付。你的合作伙伴分文不减。',
    r7: '用你的经理链接邀请合作伙伴。你额外获得他们收益的 {q}。不能邀请自己。',
    teamPaid: '已赚', mgLinks: '我的链接',
    mgLinksS: '最多创建 5 个经理链接，每个主题一个（Facebook、WhatsApp、YouTube…）。全部指向你。',
    mgLinkName: '链接名称（如 Facebook）', mgLinkMax: '你已有 5 个链接。删除一个才能创建新的。',
    lkErr_mgrmax: '你已有 5 个链接。删除一个才能创建新的。'
  });
})(window.PT_I18N = window.PT_I18N || {});
