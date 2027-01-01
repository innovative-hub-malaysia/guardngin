<?php
/**
 * What the law of Malaysia asks a website to show, for the check in law.php. One file like this for each country.
 *
 * Only what stands in our note about the law, with its source. What is open there for a lawyer is not here. It says "found" and
 * "not found", never that a website is lawful or not. In doubt a person is asked to look.
 *
 * Sources: Companies Act 2016 s. 30(2) and (4), LLP Act 2012 s. 20(3), Personal Data Protection Act 2010 s. 7, the guidelines of the
 * Commissioner on the notice, Consumer Protection (Electronic Trade Transactions) Regulations 2024, P.U. (A) 449/2024.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class GuardNgin_Law_My
 */
class GuardNgin_Law_My {

	/** GuardNgin never writes a legal text or changes a page of the client. So this is work for our team, no warning in wp-admin. */
	const TEAM = array( 'who' => 'team' );

	/** So many names and numbers of a page are looked at, the first ones and the last ones. */
	const MOST = 200;

	/** End of the name of a company or a PLT. */
	const END = '(?:sdn\.? ?,? ?bhd|sendirian berhad|berhad|bhd|p\.?l\.?t|llp|perkongsian liabiliti terhad)\b\.?';

	/** Before the name of somebody who only made the website. */
	const CREDIT = '~\b(?:design(?:ed|er)?|develop(?:ed|er|ment)?|power(?:ed)?|craft(?:ed)?|creat(?:ed|ion)|buil[td]|host(?:ed|ing)?|maintain(?:ed)?|maintenance)\b[^\n©]{0,30}?(?:\bby\b|:|\boleh\b|\|)|\b(?:website|web ?design|web ?hosting|laman web|web|site|theme|template|tema|templat|seo|(?:digital )?marketing)\b ?(?:by\b|:|oleh\b|-|\|)|\b(?:direka|dibangunkan|dibina|direkabentuk|dihoskan|diselenggara|dikuasakan|reka ?bentuk|pembangunan)\b[^\n©]{0,30}?(?:\boleh\b|:)|网[站页頁][^\n©]{0,8}?(?:由|:|by)|網[站頁][^\n©]{0,8}?(?:由|:|by)|技术支持|技術支援|技術支持|(?:设计|設計|制作|製作)[^\n©]{0,4}?(?:由|:|by)~iu';

	/** In front of a registration number. */
	const LABEL = '(?:\b(?:co(?:mpany)?|business|biz)\b\.?[ ]*(?:reg(?:istration|istered)?\b\.?)?|\breg(?:istration|istered|d)?\b\.?|\bssm\b|\broc\b|\brob\b|\bbrn\b|\bpendaftaran(?: syarikat| perniagaan)?\b|\bno\.? (?:syarikat|perniagaan)\b|注册(?:编号|号码|号)?|註冊(?:編號|號碼|號)?|公司(?:编号|号码|編號|號碼)|登记(?:编号|号码|号))[ .:#-]{0,9}(?:\b(?:no|number|nombor|num)\b)?[ .:#-]{0,9}\(?[ ]?(?:ssm|roc|rob|co\.? no\.?|no\.?)?[ .:#]{0,9}';

	/** Numbers of other offices. */
	const OTHER = '~(?:sst|gst|tax|tin|cukai|percukaian|licen[cs]e|lesen|kpk?|motac|cidb|mof|kkm|kkliu|mda|hrd|trade ?mark|patent|tel|phone|telefon|fax|faks|whatsapp|iso|halal|bank|account|akaun|税|稅|执照|电话)\W*[\w .:#-]{0,18}$~iu';

	/** What section 7(1) wants to read in the notice: name => what it is, how it can be said in English, Malay and Chinese. */
	const PARTS = array(
		'data'    => array( 'which data is collected', '~\bname\b[^\n]{0,160}(?:e-?mail|phone|contact|address|number)|(?:e-?mail|phone)[^\n]{0,80}\bname\b|\b(?:contact|identity) (?:data|details|information)\b|\bnama\b[^\n]{0,160}(?:e-?mel|e-?mail|telefon|alamat|nombor)|(?:姓名|名字|姓氏)[^\n]{0,60}(?:电邮|電郵|邮箱|郵箱|电子邮件|电话|電話|地址|手机|联络|联系)|(?:电话|電話|电邮|電郵)[^\n]{0,40}(?:姓名|名字)~iu' ),
		'purpose' => array( 'why it is used', '~\bpurposes?\b|\bwhy we\b|\bwhat [^.\n?]{1,30} for\b|\buntuk apa\b|\bin order to\b|\bso that we\b|\b(?:us(?:e|ed|es|ing)|process(?:ed|es)?|need(?:ed)?|collect(?:ed)?|kept|keep)\b[^.\n]{0,120}\b(?:to|for)\b|\bhelps? us\b|\btujuan\b|\b(?:diguna\w*|mengguna\w*|guna|gunakan|diproses|memproses|dikumpul\w*|mengumpul\w*|kumpul)\b[^.\n]{0,120}\b(?:untuk|bagi)\b|目的|用于|用於|用来|用來|用作|以便|用途|为了|為了~iu' ),
		'source'  => array( 'where the data comes from', '~\bsources?\b|\b(?:collect|obtain|receiv|gather|get|given|provid|suppl|submit)\w*\b[^.\n]{0,140}\b(?:direct(?:ly)?|from (?:you|third|our|other|the|your|a |public)|when(?:ever)? you|through|via|by you|cookies?|forms?|if you|automatically)\b|\b(?:when|information|data|details) (?:that |which )?you (?:\w+ )?(?:provide|give|fill|submit|send|contact|enter|register|complete|order|buy|write|call|visit)|\bif you (?:\w+ )?(?:contact|register|order|buy|write|call|visit|send|fill|submit|subscribe)\b[^.\n]{0,80}\b(?:receive|collect|ask|get|obtain|store|keep|record)\b|\bautomatically (?:collect|receiv|record|stor|log)\w*|\bfrom you\b|\bdaripada anda\b|\bsumber\b|\b(?:kumpul|dikumpul|mengumpul|peroleh|diperoleh|memperoleh|terima|menerima|dapat|mendapat)\w*\b[^.\n]{0,140}\b(?:daripada|dari|melalui|apabila|semasa|ketika|secara langsung|borang|kuki|jika)\b|\banda (?:\w+ )?(?:beri|berikan|isi|mengisi|hantar|menghantar|kemukakan|masukkan|menghubungi|mendaftar)|来源|來源|(?:收集|取得|获得|獲得|获取|獲取|搜集|接收)[^。\n]{0,60}(?:当|當|通过|通過|透过|透過|直接|从|從|表格|提交|填写|填寫)|您(?:所|直接|主动|自愿|在[^。\n]{0,20})?(?:提供|填写|填寫|提交|输入|输入)|您(?:联系|联络|填)~iu' ),
		'access'  => array( 'that people can see and correct their data', '~\baccess\w*\b[^.\n]{0,160}\b(?:correct|updat|amend|rectif|chang|edit)|\b(?:correct|amend|rectif)\w*\b(?! (?:this|the|our|these) (?:\w+ ){0,2}(?:policy|notice|statement|terms))[^.\n]{0,160}\b(?:access|copy|see|personal|your|data|information|details?)\b|\bupdat(?:e|ing)\b (?:or \w+ )?(?:your|any|inaccurate|incorrect|their|my|personal)\b[^.\n]{0,60}\b(?:data|information|details)\b|\b(?:view|see|review|cop(?:y|ies) of) (?:the |a |any |all )?(?:your|personal|my|what|which|data|information we)\b[^.\n]{0,60}\b(?:data|information|hold|have)\b|\b(?:akses|mengakses|capaian|melihat|menyemak)\b[^.\n]{0,160}\b(?:betul|pembetulan|membetulkan|pinda|meminda|kemas ?kini|mengemas ?kini)|\b(?:membetulkan|pembetulan|meminda|pindaan)\b|\bhak\b[^.\n]{0,60}\b(?:akses|mengakses|capaian)\b|(?:查阅|查閱|访问|訪問|存取|查看|取阅|索取|查询)[^。\n]{0,40}(?:更正|修改|更新|改正|修正|纠正)|(?:更正|修正|纠正|更新)(?!本|此|这|我们)[^。\n]{0,20}(?:资料|資料|数据|信息)~iu' ),
		'contact' => array( 'whom to ask or complain to', '~\bcontact (?:us|our|me|the)\b|\bwriting to\b|\bregistered office\b|\b(?:write|e-?mail|call|reach|ask|whatsapp) (?:to )?(?:us|our)\b|@|\bhubungi\b|\bmenghubungi\b|\bdihubungi\b|联系|聯繫|联络|聯絡|致电|来信|发邮件|(?:\+?60|\b0)1?\d[ -]?\d{3,4}[ -]?\d{3,4}~iu' ),
		'third'   => array( 'who else gets it', '~\bthird[ -]part(?:y|ies)\b|\bdisclos\w*|\bshar(?:e|ed|es|ing)\b|\bservice providers?\b|\b(?:not|never) (?:to )?(?:sell|give|pass|rent|trade)\b|\bpass(?:ed)? (?:it |them |your \w+ )?(?:on )?to\b|\bpihak ketiga\b|\b(?:di|men)?dedah\w*|\bpendedahan\b|\b(?:ber|di|per|mem)?kongsi\w*|\b(?:pembekal|penyedia) perkhidmatan\b|\btidak (?:akan )?(?:menjual|dijual|memberi)|第三方|第三者|披露|透露|分享|共享|服务供应商|服务提供商|出售|转让|转交|外泄|泄露~iu' ),
		'choice'  => array( 'how people can limit the use', '~\bwithdraw\w*|\bopt(?:ing)?[ -]?out\b|\bunsubscrib\w*|\b(?:limit|restrict)\w*\b[^.\n]{0,60}\b(?:process|use|using|data|information|collect)|\b(?:erase|delet)\w*\b[^.\n]{0,60}\b(?:your|personal|data|information)\b|\bobject\b[^.\n]{0,30}\b(?:to|processing)|\b(?:stop|cease)\b[^.\n]{0,60}\b(?:process|market|receiv|us(?:e|ing)|send|contact|messag|email)|\bno longer wish\b|\b(?:menarik|tarik|ditarik) (?:balik|semula)\b|\bpenarikan\b|\bberhenti melanggan\b|\bmembatalkan langganan\b|\bnyah ?langgan\b|\b(?:meng|di)?had(?:kan)?\b[^.\n]{0,60}\b(?:proses|guna|data|maklumat)|\bmembantah\b|\bmenghentikan\b|\bberhenti (?:mem|meng|men)|撤回|撤销|撤銷|退订|退訂|取消订阅|取消訂閱|限制|反对|反對|停止(?:使用|处理|處理|接收|发送)|不(?:再|想)(?:接收|收到)~iu' ),
		'must'    => array( 'which data is obligatory and which is not', '~\bobligatory\b|\bmandatory\b|\bcompulsory\b|\bvoluntar\w*|\boptional\b|\bobliged to (?:give|provide|supply)|\b(?:marked|asterisk)\b|\brequired (?:fields?|information|data)\b|\b(?:fields?|information|data|details)\b[^.\n]{0,60}\b(?:is|are) required\b(?! (?:by|under|to be|to (?:keep|comply)))|\byou (?:are|may be|will be) required to (?:give|provide|supply|fill)|\bmust (?:give|provide|supply|fill)|\bwajib\b|\bdiwajibkan\b|\bmandatori\b|\bsukarela\b|\btidak wajib\b|\bmesti di(?:isi|beri)|必填|必须(?:提供|填写)|必須(?:提供|填寫)|强制|強制|义务|義務|自愿|自願|选填|選填|必需|必要(?:资料|信息)~iu' ),
		'else'    => array( 'what happens without the data', '~\b(?:fail|failure|refus\w*|declin\w*|unwilling|choose not|without|(?:if|when|where|should)\b[^.\n]{0,60}\b(?:not|missing|incomplete|refus\w*|declin\w*|don.?t))\b[^.\n]{0,160}\b(?:not|cannot|can.?t|unable|impossible)\b|\b(?:may|will|might) not be able\b|\bunable to (?:process|provide|respond|reply|offer|complete|contact|deliver|serve)|\bconsequences?\b|\b(?:gagal|kegagalan|enggan|keengganan|tidak (?:mem|meng|men|di)?(?:beri|bekal|emuka|lengkap|yedia|isi)\w*|tanpa|tiada)\b[^.\n]{0,160}\b(?:tidak (?:dapat|akan|boleh)|mungkin tidak|gagal|menjejaskan)\b|\bakibat\w*|(?:不提供|未提供|拒绝提供|没有提供|未能提供|不愿|不完整|若不|如不|如果不|没有这些|缺少)[^。\n]{0,60}(?:无法|無法|不能|未能|可能无|影响)|后果|後果~iu' ),
	);

	/**
	 * The same for what comes without anybody typing it: cookies, and what a browser tells the server. It counts only on a website where no
	 * form and no shop was found. Where people give their name, a sentence about cookies does not say what happens to it.
	 */
	const AUTO = array(
		'data'   => '~\bIP[ -]?address|\binternet protocol\b|\b(?:type|kind|version|name) of (?:\w+ )?(?:browser|device)\b|\b(?:browser|device)s?(?:.s)? (?:type|version|model|information|details|data)\b|\boperating system\b|\blog files?\b|\bpages? (?:that |which )?(?:you|they|visitors|people)\b(?: have)? (?:visit|view|open|read|look|see)\w*|\b(?:technical|usage|statistical) (?:data|information)\b|\bcookies?\b(?:(?!\b(?:not|never|no|cannot)\b|n[^\w\s]t\b)[^.\n]){0,120}\b(?:remember|stor(?:e|es|ed|ing)|record|sav(?:e|es|ed|ing)|collect|count|contain|identif|track|measur)\w*\b|\balamat IP\b|\bprotokol internet\b|\bjenis (?:pelayar|peranti|penyemak imbas)\b|\bsistem (?:pengendalian|operasi)\b|\bfail log\b|\bhalaman (?:yang )?(?:anda |pelawat )?(?:lawati|dilawati|buka|dibuka|lihat|dilihat)\b|\b(?:data|maklumat) (?:teknikal|penggunaan|statistik)\b|\bkuki\b(?:(?!\b(?:tidak|bukan|tanpa)\b)[^.\n]){0,120}\b(?:(?:meng)?ingat\w*|(?:meny|dis)impan|(?:me|di)rekod\w*|(?:mengu|diku)mpul\w*|mengira|mengandungi|mengukur)\b|IP ?(?:地址|位址)|(?:浏览器|瀏覽器|设备|設備)的?(?:类型|類型|种类|種類|版本|型号|型號|信息|資訊)|操作系统|作業系統|日志|日誌|(?:技术|技術|统计|統計)(?:信息|資訊|数据|數據|资料|資料)|(?:浏览|瀏覽|访问|訪問|打开|打開|查看)(?:过|過|了)?的(?:页面|頁面|网页|網頁)|cookies?(?:(?!不|没|沒|无|無)[^。\n]){0,40}(?:记住|記住|存储|儲存|保存|记录|記錄|收集|统计|統計)~iu',
		'source' => '~\bbrowsers? (?:also |then )?(?:sends?|tells?|gives?)\b|\bservers?\b[^.\n]{0,30}\b(?:records?|logs?|stores?|saves?|notes?|writes?|keeps?)\b|\b(?:pelayar|penyemak imbas)\b[^.\n]{0,20}\b(?:menghantar|memberi\w*)\b|\bpelayan\b[^.\n]{0,30}\b(?:merekod\w*|menyimpan|mencatat\w*)\b|(?:浏览器|瀏覽器)[^。\n]{0,30}(?:发送|發送|传送|傳送|提供|发给|發給)|(?:服务器|伺服器)[^。\n]{0,20}(?:记录|記錄|保存|储存|儲存)~iu',
		'choice' => '~\b(?:block|refus|reject|declin|disabl|delet|clear|remov|switch|turn\w* off|not accept)\w*\b[^.\n]{0,60}\bcookies?\b|\bturn\w* cookies? off\b|\b(?:manag|control)\w*\b[^.\n]{0,30}\bcookies?\b|\bcookies?\b(?:(?!\b(?:not|never|no|cannot)\b|n[^\w\s]t\b)[^.\n]){0,60}\b(?:block|refus|reject|declin|disabl|delet|clear|remov|switch|turn\w* off|not accept)\w*\b|\b(?:sekat|menyekat|disekat|tolak|menolak|ditolak|padam\w*|memadam\w*|dipadam\w*|matikan|mematikan|dimatikan|nyahaktif\w*|menyahaktif\w*|dinyahaktif\w*|buang|membuang|hapus\w*|menghapus\w*)\b[^.\n]{0,60}\bkuki\b|\bkuki\b(?:(?!\b(?:tidak|bukan|tanpa)\b)[^.\n]){0,60}\b(?:sekat|menyekat|disekat|tolak|menolak|ditolak|padam\w*|memadam\w*|dipadam\w*|matikan|mematikan|dimatikan|nyahaktif\w*|menyahaktif\w*|dinyahaktif\w*|buang|membuang|hapus\w*|menghapus\w*)\b|(?:拒绝|拒絕|禁用|停用|关闭|關閉|删除|刪除|清除|阻止|封锁|封鎖|屏蔽)[^。\n]{0,20}cookies?|cookies?(?:(?!不|没|沒|无|無)[^。\n]){0,20}(?:拒绝|拒絕|禁用|停用|关闭|關閉|删除|刪除|清除|阻止|封锁|封鎖|屏蔽)~iu',
		'must'   => '~\b(?:block|refus|reject|declin|disabl|delet|clear|remov|switch|turn\w* off|not accept)\w*\b[^.\n]{0,60}\bcookies?\b|\bturn\w* cookies? off\b|\b(?:manag|control)\w*\b[^.\n]{0,30}\bcookies?\b|\bcookies?\b(?:(?!\b(?:not|never|no|cannot)\b|n[^\w\s]t\b)[^.\n]){0,60}\b(?:block|refus|reject|declin|disabl|delet|clear|remov|switch|turn\w* off|not accept)\w*\b|\b(?:sekat|menyekat|disekat|tolak|menolak|ditolak|padam\w*|memadam\w*|dipadam\w*|matikan|mematikan|dimatikan|nyahaktif\w*|menyahaktif\w*|dinyahaktif\w*|buang|membuang|hapus\w*|menghapus\w*)\b[^.\n]{0,60}\bkuki\b|\bkuki\b(?:(?!\b(?:tidak|bukan|tanpa)\b)[^.\n]){0,60}\b(?:sekat|menyekat|disekat|tolak|menolak|ditolak|padam\w*|memadam\w*|dipadam\w*|matikan|mematikan|dimatikan|nyahaktif\w*|menyahaktif\w*|dinyahaktif\w*|buang|membuang|hapus\w*|menghapus\w*)\b|(?:拒绝|拒絕|禁用|停用|关闭|關閉|删除|刪除|清除|阻止|封锁|封鎖|屏蔽)[^。\n]{0,20}cookies?|cookies?(?:(?!不|没|沒|无|無)[^。\n]){0,20}(?:拒绝|拒絕|禁用|停用|关闭|關閉|删除|刪除|清除|阻止|封锁|封鎖|屏蔽)|\b(?:necessary|essential)\b[^.\n]{0,30}\bcookies?\b|\bcookies?\b[^.\n]{0,60}\b(?:necessary|essential)\b|\bkuki\b[^.\n]{0,40}\b(?:perlu|penting|diperlukan)\b|必要[^。\n]{0,8}cookies?|cookies?[^。\n]{0,20}必要~iu',
		'else'   => '~\b(?:if|when|without)\b[^.\n]{0,120}\b(?:affect|limit|impair|reduc|los[ei])\w*\b[^.\n]{0,40}\b(?:features?|functions?|parts?|services?|experience|use|(?:web)?site)\b|\b(?:if|when|without|then|otherwise)\b[^.\n]{0,120}\b(?:not|no longer|cannot|can.?t|less)\b[^.\n]{0,30}\b(?:work|function|display|availab|load)\w*|\b(?:not|no longer|cannot|can.?t|less)\b[^.\n]{0,30}\b(?:work|function|display|availab|load)\w*\b[^.\n]{0,60}\b(?:if|when|without)\b|\b(?:jika|sekiranya|apabila|tanpa)\b[^.\n]{0,120}\b(?:menjejaskan|terjejas)\b|\b(?:jika|sekiranya|apabila|tanpa)\b[^.\n]{0,120}\b(?:tidak|kurang)\b[^.\n]{0,30}\b(?:berfungsi|dipaparkan|tersedia)\b|\b(?:tidak|kurang)\b[^.\n]{0,30}\b(?:berfungsi|dipaparkan|tersedia)\b[^.\n]{0,60}\b(?:jika|sekiranya|apabila|tanpa)\b|(?:如果|若|当|當)[^。\n]{0,40}(?:无法|無法|不能|不会|不會)[^。\n]{0,12}(?:使用|运作|運作|显示|顯示|工作)|(?:如果|若|当|當)[^。\n]{0,40}(?:影响|影響)~iu',
	);

	/**
	 * The same where the forms do not ask for a name, such as one for a newsletter: what the text says of the one thing that they ask for.
	 */
	const ASKED = array(
		'email' => '~(?<!not )(?<!never )(?<!n.t )\b(?:collect|stor(?:e|es|ed|ing)|sav(?:e|es|ed|ing)|keep|kept|record|us(?:e|es|ed|ing)|need|ask(?:s|ed|ing)? (?:you )?for|process|hold(?!ing)|giv|provid|enter|leav)\w*\b(?:(?!\b(?:not|never|no|cannot)\b|n[^\w\s]t\b)[^.]){0,80}?(?<!our )(?<!this )(?<!following )\b(?:e-?mail address(?:es)?|your e-?mails?)\b(?!\W{0,6}(?:is\W{1,4})?(?:\(email\)|[\w.+-]{1,64}@|\d))|\b(?:your|their|the) (?:e-?mail address(?:es)?|e-?mails?)\b(?:(?!\b(?:not|never|no|cannot)\b|n[^\w\s]t\b)[^.\n]){0,60}\b(?:collected|stored|saved|kept|used|recorded|processed|needed|required|added)\b|\b(?:kumpul|mengumpul\w*|simpan|menyimpan|guna\w*|mengguna\w*|perlukan|memerlukan|minta|meminta|beri|berikan|memberi\w*|masukkan|memasukkan|merekod\w*|memproses)\b(?:(?!\b(?:tidak|bukan|tanpa)\b)[^.]){0,80}?\b(?:alamat )?(?:e-?mel|e-?mail)\b(?! kami\b)(?!\W{0,6}(?:is\W{1,4})?(?:\(email\)|[\w.+-]{1,64}@|\d))|\b(?:alamat )?(?:e-?mel|e-?mail) anda\b(?:(?!\b(?:tidak|bukan)\b)[^.\n]){0,60}\b(?:dikumpul\w*|disimpan|diguna\w*|diproses|direkod\w*|diperlukan)\b|(?:收集|储存|儲存|保存|存储|使用|需要|提供|填写|填寫|输入|輸入|留下|记录|記錄|处理|處理)(?:(?!不|没|沒)[^。]){0,30}?(?<!我们的)(?<!我們的)(?:电邮|電郵|邮箱|郵箱|电子邮件|電子郵件|邮件地址)(?!\W{0,6}(?:is\W{1,4})?(?:\(email\)|[\w.+-]{1,64}@|\d))|(?:您|你)的(?:电邮|電郵|邮箱|郵箱|电子邮件|電子郵件|邮件地址)(?:(?!不|没|沒)[^。\n]){0,20}(?:(?:收集|储存|儲存|保存|存储|使用|需要|提供|填写|填寫|输入|輸入|留下|记录|記錄|处理|處理)|用于|用於)~iu',
		'phone' => '~(?<!not )(?<!never )(?<!n.t )\b(?:collect|stor(?:e|es|ed|ing)|sav(?:e|es|ed|ing)|keep|kept|record|us(?:e|es|ed|ing)|need|ask(?:s|ed|ing)? (?:you )?for|process|hold(?!ing)|giv|provid|enter|leav)\w*\b(?:(?!\b(?:not|never|no|cannot)\b|n[^\w\s]t\b)[^.]){0,80}?(?<!our )(?<!this )(?<!following )\b(?:(?:tele|mobile |hand)?phone numbers?|(?:mobile|whatsapp|contact) numbers?|your (?:tele|hand)?phone|your mobile)\b(?!\W{0,6}(?:is\W{1,4})?(?:\(email\)|[\w.+-]{1,64}@|\d))|\b(?:your|their|the) (?:(?:tele|mobile |hand)?phone numbers?|(?:mobile|whatsapp|contact) numbers?|(?:tele|hand)?phone|your mobile)\b(?:(?!\b(?:not|never|no|cannot)\b|n[^\w\s]t\b)[^.\n]){0,60}\b(?:collected|stored|saved|kept|used|recorded|processed|needed|required|added)\b|\b(?:kumpul|mengumpul\w*|simpan|menyimpan|guna\w*|mengguna\w*|perlukan|memerlukan|minta|meminta|beri|berikan|memberi\w*|masukkan|memasukkan|merekod\w*|memproses)\b(?:(?!\b(?:tidak|bukan|tanpa)\b)[^.]){0,80}?\b(?:nombor|no\.?) (?:telefon|whatsapp|untuk dihubungi)\b(?! kami\b)(?!\W{0,6}(?:is\W{1,4})?(?:\(email\)|[\w.+-]{1,64}@|\d))|\b(?:nombor|no\.?) (?:telefon|whatsapp|untuk dihubungi) anda\b(?:(?!\b(?:tidak|bukan)\b)[^.\n]){0,60}\b(?:dikumpul\w*|disimpan|diguna\w*|diproses|direkod\w*|diperlukan)\b|(?:收集|储存|儲存|保存|存储|使用|需要|提供|填写|填寫|输入|輸入|留下|记录|記錄|处理|處理)(?:(?!不|没|沒)[^。]){0,30}?(?<!我们的)(?<!我們的)(?:电话|電話|手机|手機)(?!\W{0,6}(?:is\W{1,4})?(?:\(email\)|[\w.+-]{1,64}@|\d))|(?:您|你)的(?:电话|電話|手机|手機)(?:(?!不|没|沒)[^。\n]){0,20}(?:(?:收集|储存|儲存|保存|存储|使用|需要|提供|填写|填寫|输入|輸入|留下|记录|記錄|处理|處理)|用于|用於)~iu',
	);

	/** Sentences of many templates that say nothing about the parts above, but have their words. */
	const NOTHING = array(
		// By using our website you agree to this policy. Only up to this word: what comes then can be a purpose.
		'~\bby (?:using|accessing|visiting|browsing|continuing|entering)\b[^.\n]{0,80}\b(?:consent|agree|accept|acknowledge)\w*\b[^.\n]{0,60}\b(?:policy|notice|terms|statement|conditions)\b(?: and (?:agree|consent) to (?:its|the|these|our) terms)?~iu',
		// If you do not agree, do not use it.
		'~\bif you (?:do not|don.?t|disagree)\b[^.\n]{0,40}\b(?:agree|accept|with)\b[^.\n]{0,120}\b(?:do not|don.?t|should not|must not|may not|cease|stop|leave|refrain|discontinue)\b[^.\n]{0,60}\b(?:us(?:e|ing)|access\w*|visit\w*|brows\w*|leave|site|website)\b[^.;\n]{0,80}~iu',
		'~\b(?:jika|sekiranya) anda tidak (?:ber)?setuju\b[^.\n]{0,120}\b(?:jangan|berhenti|tidak (?:boleh|patut))\b[^.\n]{0,60}\b(?:guna\w*|menggunakan|melayari|laman)\b[^.;\n]{0,80}~iu',
		// It does not apply to what is collected in another way.
		'~\b(?:not|never) (?:be )?(?:appl(?:y|icable)|cover)\b[^.\n]{0,60}\b(?:information|data)\b[^.;\n]{0,80}~iu',
	);

	/** A sentence for people of other countries only. "Every visitor, also from Europe" is not one. */
	const ABROAD = '~\b(?:you are|you.re|as|for) (?:an? |all )?(?:european|eu|eea|uk|british|californian?)(?: union| economic area)? (?:resident|citizen|consumer|user|visitor)s?\b|\b(?:you are|you.re|if you|for (?:residents|users|visitors)|resident) (?:an? )?(?:residents?|citizens?|located|live|based|reside|living)? ?(?:of|in) (?:the )?(?:european|eu|eea|uk|united kingdom|california)\b~iu';

	/** Words that a template leaves for somebody to fill in. */
	const TEMPLATE = array(
		'~[\[<{]{1,2} ?(?:your|the|my|our|insert|enter|add|put|fill|company|business|organi[sz]ation|website|web ?site|site|domain|store|shop|app|legal|full|owner|date|name|e-?mail|address|phone|contact|country|state|url|link|effective|nama|syarikat|tarikh|alamat|e-?mel|masukkan|isi|laman|nombor|公司|网站|填|您的公司|日期|名称|地址|电邮|插入)[^\]>}\n]{0,60}[\]>}]{1,2}~iu',
		'~\b(?:[\w.+-]{1,64}@|www\.|https?://)?(?:example|yourdomain|your-domain|yoursite|yourwebsite|your-website|yourcompany|your-company|yourstore|domainname|companyname|mywebsite|websitename)\.(?:com|net|org|my|com\.my)\b~i',
		'~\bSuggested text:~i',
		'~\blorem ipsum\b~i',
		'~\bwebste\b~i', // A writing mistake in the text of a well known generator. It stands on many websites.
		'~(?<![\w*])X{3,}(?![\w*])~',
		'~\bYour (?:Company|Business|Website|Store|Shop) Name\b|\bYOUR COMPANY\b|\b(?:Company|Business|Website) Name(?= (?:is|we|is committed|and|collects|respects|Sdn|\(|will|may|values|operates))~',
		'~\b(?:ABC|XYZ) (?:Company|Sdn\.? ?Bhd|Enterprise|Berhad|Corp\w*|Limited|Ltd)\b~i',
		'~\b(?:on|by|of|at|to|contact|is|name|date|oleh|pada|di) ?:? ?_{4,}~iu',
	);

	/** Companies that many policies name because they get data. Nobody takes them for the owner of the website. */
	const PROVIDERS = '~google|meta platforms|facebook|microsoft|automattic|stripe|paypal|ipay ?88|billplz|razer|curlec|revenue monster|senangpay|toyyibpay|mailchimp|intuit|amazon|cloudflare|hotjar|linkedin|tiktok|bytedance|shopify|woocommerce|pos malaysia|j ?& ?t|gdex|ninja ?van|dhl|fedex|lalamove|grab|touch.?n.?go|tng digital|payments network|paynet|bank|easyparcel|city-?link|exabytes|shinjiru|serverfreak|zoho|hubspot|salesforce|zendesk|apple|twitter|adyen|atome|shopee|lazada|insurans|takaful~i';

	/** Words in names of companies that say nothing about whose it is. */
	const PLAIN = array( 'sdn', 'bhd', 'berhad', 'plt', 'llp', 'the', 'and', 'dan', 'malaysia', 'group', 'holdings', 'holding', 'global', 'international', 'services', 'service', 'trading', 'resources', 'solutions', 'enterprise', 'company', 'management', 'consultancy', 'consulting', 'marketing', 'industries', 'industry', 'technology', 'technologies', 'com', 'www', 'online', 'store', 'shop', 'official', 'website', 'asia', 'corporation', 'ventures', 'engineering', 'design', 'digital', 'media', 'contact', 'about', 'privacy', 'policy', 'notice', 'please', 'email', 'data', 'personal', 'this', 'your', 'for', 'home', 'pte', 'ltd', 'limited' );

	/** What the regulations want to see before somebody buys: name => what it is, how it looks. */
	const SHOP = array(
		'address'  => array( 'the address of the seller', '~\b\d{5},? +[A-Z][a-z]|\b\d{5},? +(?:kuala|petaling|shah|johor|george|kota|ipoh|melaka|seremban|klang)|\b(?:address|alamat)\b ?:|\b(?:jalan|jln|lorong|persiaran|lebuh|taman) [\w/]+|地址~iu' ),
		'email'    => array( 'an email address', '~@~' ),
		'phone'    => array( 'a phone number', '~(?:\+? ?6 ?0|\b0)[ -]?\d{1,2}[ -]?\d{3,4}[ -]?\d{3,4}\b|\b1[38]00[ -]?\d{2}[ -]?\d{4}\b~' ),
		'delivery' => array( 'what the delivery costs', '~(?:shipping|delivery|postage|courier|penghantaran|kos pos|caj pos|bayaran pos)[^\n]{0,120}(?:\bRM ?\d|free|percuma|fee|cost|charge|rate|caj|kos|kadar|calculated)|(?:\bRM ?\d|free|percuma|fee|cost|charge|kos|caj)[^\n]{0,60}(?:shipping|delivery|postage|penghantaran|pos)\b|运费|運費|邮费|郵費|包邮|包郵|免运|免運~iu' ),
		'time'     => array( 'how long the delivery takes', '~(?:ship|deliver|arriv|dispatch|courier|receiv|hantar|penghantaran|sampai|terima|tiba)[^\n]{0,150}?\d[^\n]{0,20}?\b(?:days?|hours?|weeks?|hari|jam|minggu)\b|\d[^\n]{0,20}?\b(?:days?|hours?|hari|jam|minggu)\b[^\n]{0,80}(?:ship|deliver|arriv|dispatch|hantar|penghantaran|sampai)|\b(?:same|next)[ -]day (?:delivery|shipping|dispatch)|(?:送|发货|發貨|寄|到货|运)[^\n]{0,40}\d[^\n]{0,8}(?:天|日|小时|周)|\d[^\n]{0,8}(?:天|日|小时)[^\n]{0,20}(?:送|发货|寄|到)~iu' ),
		'payment'  => array( 'how people can pay', '~\bpayments?\b|\bpay (?:with|by|via|using|at)\b|\bpembayaran\b|\bbayaran (?:melalui|dengan|dalam talian)|\bbayar (?:melalui|dengan|guna)|\bFPX\b|\bcredit card|\bkad kredit|\bonline banking|\bbank transfer|\bpindahan bank|\be-?wallet|\bcash on delivery\b|\bCOD\b|付款|支付|信用卡|转账|轉賬~iu' ),
	);

	/**
	 * Does a footer look like one from this country? Only strong signs: the word "Malaysia" alone also stands in the footers of others.
	 *
	 * @param string $text Text of a footer.
	 * @return bool
	 */
	public static function is_here( $text ) {
		foreach ( self::names( $text ) as $n ) {
			if ( ! $n['credit'] && ! preg_match( '~llp\W*$~i', $n['name'] ) ) {
				return true;
			}
		}
		return 1 === preg_match( '~\+? ?60 ?[ (-]?1?\d[ )-]{0,2}\d{3,4}[ -]?\d{3,4}|\b\d{5},? +[^\d\n]{3,60}\b(?:malaysia|selangor|kuala lumpur|johor|penang|pulau pinang|perak|sabah|sarawak|melaka|malacca|negeri sembilan|pahang|kedah|kelantan|terengganu|perlis|labuan|putrajaya|w\.? ?p\.?)\b~i', $text );
	}

	/**
	 * Names of companies in a text.
	 *
	 * @param string $text Text of GuardNgin_Law_Page.
	 * @return array Each with name, type (company, llp), credit (it only made the website), at, end.
	 */
	public static function names( $text ) {
		$out  = array();
		$last = 0;
		preg_match_all( '~(?<![\p{L}\p{N}])' . self::END . '~iu', $text, $m, PREG_OFFSET_CAPTURE );
		foreach ( GuardNgin_Law_Page::some( $m[0], self::MOST ) as list( $word, $at ) ) {
			$end   = $at + strlen( $word );
			$from  = max( $last, $at - 200 );
			$lines = explode( "\n", self::whole( substr( $text, $from, $at - $from ) ) );
			$line  = array_pop( $lines );
			$last  = $end;
			if ( ! preg_match( '~[\p{L}\p{N}]~u', $line ) && $lines ) {
				$line = array_pop( $lines ); // "Kilang Roti" and "Sdn Bhd" stand in two lines.
			}
			$above = $lines ? trim( end( $lines ) ) : '';
			$say   = preg_match( '~(?:\bby|:|\boleh|由)$~iu', $above ) ? $above . ' ' . $line : $line; // So can "Designed by".
			$made  = preg_match( self::CREDIT, $say ) || ( preg_match( '~由[^\n]*$~u', $say ) && preg_match( '~^\W{0,3}(?:设计|設計|开发|開發|制作|製作|建设|维护)~u', self::whole( substr( $text, $end, 40 ) ) ) );
			$name  = self::clean( $line );
			$word  = 1 === substr_count( $word, '.' ) ? rtrim( $word, '.' ) : $word; // The end of a sentence, and not "Sdn. Bhd.".
			if ( '' !== $name ) {
				$out[] = array(
					'name'   => trim( $name . ' ' . $word, ' ,' ),
					'type'   => preg_match( '~^(?:p\.?l\.?t|llp|perkongsian)~i', $word ) ? 'llp' : 'company',
					'credit' => (bool) $made,
					'at'     => $at,
					'end'    => $end,
				);
			}
		}
		return $out;
	}

	/**
	 * The name without what stands in front of it in the line.
	 *
	 * @param string $name Words before "Sdn Bhd".
	 * @return string Empty: there is no name.
	 */
	private static function clean( $name ) {
		foreach ( array(
			'~^.*(?:©|\(c\)|\bcopyright(?:ed)?\b|\bhak ?cipta(?: terpelihara)?\b|\ball rights reserved\b|\bterpelihara\b|版权所有|版權所有)\W*~iu',
			'~^\W*(?:19|20)\d\d(?: ?- ?(?:(?:19|20)?\d\d|present|now))?\b\W*(?=\S)~iu',
			'~^.*\b(?:(?:owned|operated|managed|brought to you|run|dikendalikan|diuruskan|dimiliki)(?: and \w+)? (?:by|oleh)|(?:brand|division|subsidiary|member|part|unit|trade ?mark|jenama|anak syarikat|milik) (?:of|oleh|di bawah)|(?:by|oleh|milik)) ~iu',
			'~^.*\p{L}{4,}[.!?:;] (?=[\p{Lu}\p{Han}])~u',
			'~^.*[|•·"“”]\s*(?=\S)~u',
		) as $cut ) {
			$name = (string) preg_replace( $cut, '', $name );
		}
		// "We at Kedai Roti" in a sentence: the name is what has large letters.
		if ( preg_match( '~(?:^| )((?:[\p{Lu}\p{N}\p{Han}&(][^ ]*)(?: (?:[\p{Lu}\p{N}\p{Han}&(][^ ]*|and|of|the|dan))*) *$~u', $name, $m ) ) {
			$name = $m[1];
		}
		$name = trim( (string) preg_replace( '~\s+~u', ' ', $name ), " .,-/\"'" );
		// "Kedai Teh (M)" keeps its brackets, "(Kedai Teh" and "1234-A) Kedai Teh" had only one.
		$open = substr_count( $name, '(' ) - substr_count( $name, ')' );
		$name = trim( $open > 0 ? ltrim( $name, '( ' ) : ( $open < 0 ? trim( $name, ') ' ) : ( preg_match( '~^\([^()]*\)$~', $name ) ? trim( $name, '()' ) : $name ) ) );
		return preg_match( '~\p{L}|\d~u', $name ) ? $name : '';
	}

	/**
	 * A piece of a text without the half letters at its ends.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function whole( $text ) {
		return preg_match( '~~u', $text ) ? $text : (string) preg_replace( array( '~^[\x80-\xBF]{1,3}~', '~[\xC0-\xFF][\x80-\xBF]{0,3}$~' ), '', $text );
	}

	/**
	 * Registration numbers in a text, right and wrong ones.
	 *
	 * @param string $text  Text.
	 * @param array  $names From names().
	 * @return array Each with value, is (new, old, bad), kind (company, foreign, business, llp or empty), at.
	 */
	public static function numbers( $text, $names ) {
		$found = array();
		$add   = static function ( $at, $value, $is, $kind ) use ( &$found ) {
			foreach ( $found as $one ) {
				if ( $at < $one['at'] + strlen( $one['value'] ) && $at + strlen( $value ) > $one['at'] ) {
					return; // A part of a number that is known already.
				}
			}
			$found[] = compact( 'at', 'value', 'is', 'kind' );
		};
		$kinds = array( 1 => 'company', 2 => 'foreign', 3 => 'business', 4 => 'llp' );
		preg_match_all( '~(?<![\w-])(1[89]\d\d|20\d\d) ?0([1-4]) ?(\d{2} ?\d{2} ?\d{2})(?!\d)~', $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER );
		foreach ( GuardNgin_Law_Page::some( $m, self::MOST ) as $one ) {
			if ( (int) $one[1][0] <= (int) gmdate( 'Y' ) + 1 && ! preg_match( self::OTHER, self::before( $text, $one[0][1] ) ) ) {
				$add( $one[0][1], $one[0][0], 'new', $kinds[ (int) $one[2][0] ] );
			}
		}
		// The old ones: LLP0012345-LGN, SA0123456-X or 002345678-K, 1312525-A.
		preg_match_all( '~\bLLP ?\d{6,8} ?- ?[A-Z]{2,4}\b~', $text, $m, PREG_OFFSET_CAPTURE );
		foreach ( GuardNgin_Law_Page::some( $m[0], self::MOST ) as $one ) {
			$add( $one[1], $one[0], 'old', 'llp' );
		}
		preg_match_all( '~(?<![\w-])(?:[A-Z]{2} ?\d{7}|\d{9}) ?- ?[A-Z]\b~', $text, $m, PREG_OFFSET_CAPTURE );
		foreach ( GuardNgin_Law_Page::some( $m[0], self::MOST ) as $one ) {
			$add( $one[1], $one[0], 'old', 'business' );
		}
		$ends = array_column( $names, 'end' );
		preg_match_all( '~(?<![\w-])\d{1,7} ?-? ?[A-Z](?![\w-])~i', $text, $m, PREG_OFFSET_CAPTURE );
		foreach ( GuardNgin_Law_Page::some( $m[0], self::MOST ) as $one ) {
			$front = self::before( $text, $one[1] );
			$end   = max( array_merge( array( 0 ), array_filter( $ends, static function ( $e ) use ( $one ) {
				return $e <= $one[1];
			} ) ) );
			$near  = preg_match( '~' . self::LABEL . '\(?$~iu', $front ) || ( $end && $one[1] - $end < 12 && preg_match( '~^\W*$~u', self::whole( substr( $text, $end, $one[1] - $end ) ) ) );
			$long  = preg_match( '~^\d{5,7} ?- ?[A-Z]$~', $one[0] );
			// "No. 12-A, Jalan ..." is a house. A short number counts only behind the name or behind its label.
			if ( ( $long || ( $near && preg_match( '~^\d{2,7} ?-? ?[A-Z]$~', $one[0] ) ) ) && ! preg_match( self::OTHER, $front ) ) {
				$add( $one[1], $one[0], 'old', 'company' );
			}
		}
		// What stands in the place of a number and is none.
		$bad = array();
		preg_match_all( '~' . self::LABEL . '\(?([A-Z]{0,3} ?\d[\d -]{3,18}\d(?: ?- ?[A-Z]{1,3}\b)?)~iu', $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER );
		foreach ( GuardNgin_Law_Page::some( $m, self::MOST ) as $one ) {
			$bad[] = array( $one[1][0], $one[1][1], $one[0][1] );
		}
		foreach ( $ends as $end ) {
			if ( preg_match( '~\G[ \n]{0,2}[(\[]? ?(?:' . self::LABEL . ')?[(\[]? ?([A-Z]{0,3} ?\d[\d -]{3,18}\d(?: ?- ?[A-Z]{1,3}\b)?)~iu', $text, $one, PREG_OFFSET_CAPTURE, $end ) ) {
				$bad[] = array( $one[1][0], $one[1][1], $one[0][1] );
			}
		}
		foreach ( $bad as list( $value, $at, $from ) ) {
			$digits = strlen( preg_replace( '~\D~', '', $value ) );
			if ( $digits >= 5 && $digits <= 15 && ! preg_match( '~^(?:\+? ?60|0\d{1,2}[ -])~', $value ) && ! preg_match( self::OTHER, self::before( $text, $from ) ) && ! preg_match( self::OTHER, self::before( $text, $at ) ) ) {
				$add( $at, $value, 'bad', '' );
			}
		}
		return $found;
	}

	/**
	 * The words in front of a place, in the same line.
	 *
	 * @param string $text Text.
	 * @param int    $at   Place.
	 * @return string
	 */
	private static function before( $text, $at ) {
		$part = substr( $text, max( 0, $at - 60 ), min( 60, $at ) );
		$line = strrpos( $part, "\n" );
		return self::whole( false === $line ? $part : substr( $part, $line + 1 ) );
	}

	/**
	 * What a text says about the company behind the website.
	 *
	 * @param string $text Text.
	 * @return array names, type (company, llp, business or empty), number (ok, old, wrong, none), shown (the number).
	 */
	public static function company( $text ) {
		$names = self::names( $text );
		$own   = array_values( array_filter( $names, static function ( $n ) {
			return ! $n['credit'];
		} ) );
		$type  = $own ? $own[0]['type'] : '';
		$state = array( 'ok' => '', 'wrong' => '', 'old' => '' );
		$kind  = '';
		foreach ( self::numbers( $text, $names ) as $n ) {
			$near = null;
			foreach ( $names as $name ) {
				$near = $name['end'] <= $n['at'] && $n['at'] - $name['end'] < 90 ? $name : $near;
			}
			if ( $near && $near['credit'] ) {
				continue; // The number of the web designer.
			}
			$fits = ! $near || in_array( $n['kind'], array( '', 'foreign', $near['type'] ), true );
			$is   = 'bad' === $n['is'] || ! $fits ? 'wrong' : ( 'new' === $n['is'] ? 'ok' : 'old' );
			$kind = 'wrong' !== $is && ! $kind ? $n['kind'] : $kind;
			$state[ $is ] = $state[ $is ] ? $state[ $is ] : trim( $n['value'] );
		}
		$number = $state['ok'] ? 'ok' : ( $state['wrong'] ? 'wrong' : ( $state['old'] ? 'old' : 'none' ) );
		if ( ! $type ) {
			$trade = preg_match( '~(?:©|\(c\)|copyright|hak ?cipta|\b20\d\d)[^\n]{0,60}\b(?:enterprises?|trading|perniagaan)\b|^(?:[^\W\d][\w&\'-]* ){1,5}(?:enterprises?|trading)\b\W*(?:\(|$)|^perniagaan \w+(?: \w+){0,4} ?$~imu', $text );
			$type  = 'business' === $kind || ( ! $kind && $trade ) ? 'business' : ( 'foreign' === $kind ? 'company' : $kind );
		}
		return array(
			'names'  => array_slice( array_values( array_unique( array_column( $own, 'name' ) ) ), 0, 4 ),
			'type'   => $type,
			'number' => $number,
			'shown'  => 'none' === $number ? '' : $state[ $number ],
		);
	}

	/**
	 * What this country wants to know of a page. No names of people, no email addresses and no phone numbers are in it.
	 *
	 * @param array $page From GuardNgin_Law_Page::read().
	 * @param array $is   What the page is: home, policy, contact, product, terms, delivery.
	 * @return array
	 */
	public static function facts( $page, $is ) {
		$foot = self::company( $page['foot'] );
		if ( ! $foot['names'] || 'ok' !== $foot['number'] ) {
			// Perhaps it stands at the top, or in the text of the page. Only when both are there: other companies have a name too.
			$all  = self::company( $page['text'] );
			$foot = $all['names'] && 'ok' === $all['number'] ? $all : $foot;
		}
		$out = array(
			'company'  => $foot,
			// Without the links to posts and products (news): a list of the newest ones changes every week.
			'foot'     => GuardNgin_Law_Page::sum( str_replace( array_filter( array_column( array_filter( $page['links'], static function ( $l ) {
				return ! empty( $l['news'] );
			} ), 'text' ) ), ' ', $page['foot'] ) ),
			'pictures' => $page['pictures'],
			'linked'   => false,
			'forms'    => $page['forms'],
			'frames'   => $page['frames'],
			'trackers' => $page['trackers'],
			'buy'      => $page['buy'],
		);
		foreach ( $page['links'] as $l ) {
			if ( ( $l['foot'] || ! $page['found'] ) && self::is_policy( $l ) ) {
				$out['linked'] = true;
			}
		}
		// Behind "Bahasa Malaysia" can also be the home page in that language.
		if ( in_array( 'policy', $is, true ) && ( ! in_array( 'perhaps', $is, true ) || preg_match_all( GuardNgin_Law_Page::PRIVACY, $page['main'] ) > 2 ) ) {
			$out['policy'] = self::policy( $page['main'] ) + array( 'widget' => $page['widget'] );
		}
		if ( array_intersect( array( 'product', 'terms', 'delivery', 'contact', 'home' ), $is ) ) {
			$out['shop'] = array();
			$links       = implode( "\n", array_column( $page['links'], 'href' ) );
			foreach ( self::SHOP as $name => $look ) {
				if ( 0 !== preg_match( $look[1], $page['text'] ) || ( 'email' === $name && false !== stripos( $links, 'mailto:' ) ) || ( 'phone' === $name && preg_match( '~(?:tel:|wa\.me/|whatsapp\.com/send)~i', $links ) ) ) {
					$out['shop'][] = $name;
				}
			}
			$out['langs'] = GuardNgin_Law_Page::languages( $page['main'] );
			$out['words'] = GuardNgin_Law_Page::sum( $page['main'] );
		}
		return $out;
	}

	/**
	 * Is this a link to the privacy policy? Not to the one of Google.
	 *
	 * @param array $link href, text.
	 * @return bool
	 */
	public static function is_policy( $link ) {
		$href = strtolower( $link['href'] );
		if ( '' === $href || '#' === $href[0] || preg_match( '~^(?:mailto|tel|javascript):|policies\.google\.com|(?:facebook|instagram|whatsapp|linkedin|tiktok|twitter|automattic|hcaptcha|cloudflare|stripe|paypal|microsoft|mailchimp|hubspot)\.com|wordpress\.org~', $href ) ) {
			return false;
		}
		if ( preg_match( '~(?:privacy|privasi|pdpa)[\w-]*/?(?:$|[?#])|data-protection|perlindungan-data~', $href ) ) {
			return true;
		}
		// Not a news item with "personal data" in its title.
		return strlen( $link['text'] ) < 90 && preg_match( GuardNgin_Law_Page::PRIVACY, $link['text'] ) && preg_match( '~\b(?:policy|notice|statement|privacy|pdpa|act)\b|privasi|notis|dasar|polisi|隐私|私隐|隱私|私隱|个人资料|個人資料~iu', $link['text'] );
	}

	/**
	 * Other pages that can have the same policy in another language.
	 *
	 * @param array $page A page with a policy, from GuardNgin_Law_Page::read().
	 * @return array Addresses.
	 */
	public static function more_policies( $page ) {
		$out = array_values( array_intersect_key( $page['others'], array( 'ms' => 1, 'en' => 1 ) ) );
		foreach ( $page['links'] as $l ) {
			if ( self::is_policy( $l ) || preg_match( '~^\W*(?:bahasa(?: malaysia| melayu)?|malay|melayu|bm|english|en|eng)\W*$~i', $l['text'] ) ) {
				$out[] = $l['href'];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * A text without some sentences. When a pattern does not work, all of it stays.
	 *
	 * @param array  $looks Patterns.
	 * @param string $text  Text.
	 * @return string
	 */
	private static function cut( $looks, $text ) {
		foreach ( $looks as $look ) {
			$less = preg_replace( $look, ' ', $text );
			$text = null === $less ? $text : $less;
		}
		return $text;
	}

	/**
	 * What a privacy policy says.
	 *
	 * @param string $text Its text.
	 * @return array langs, missing (names of PARTS), auto (those of them that the text says about cookies and technical data, see AUTO), asked (names of
	 *               ASKED that it says are collected), far (those of missing that it says only to people abroad), template (what somebody forgot), names, mails (domains), named (services), date,
	 *               user (the old word), long (number of words), sum, seen (its words, see bare()).
	 */
	public static function policy( $text ) {
		$missing = array();
		$auto    = array();
		$far     = array();
		$say     = self::cut( self::NOTHING, $text );
		$here    = implode( '', array_filter( (array) preg_split( '~(?<=[.\n])~', $say ), static function ( $sentence ) {
			return 1 !== preg_match( self::ABROAD, $sentence );
		} ) );
		foreach ( self::PARTS as $name => $look ) {
			$right = in_array( $name, array( 'access', 'choice' ), true ); // Only these two are rights. A template gives them to people in Europe.
			if ( 0 === preg_match( $look[1], $right ? $here : $say ) ) {
				$missing[] = $name;
				if ( isset( self::AUTO[ $name ] ) && 0 !== preg_match( self::AUTO[ $name ], $right ? $here : $say ) ) {
					$auto[] = $name;
				}
				if ( $right && 0 !== preg_match( $look[1], $say ) ) {
					$far[] = $name;
				}
			}
		}
		$forgot = array();
		$plain  = str_replace( '(email)@hidden', ' ', $text );
		foreach ( self::TEMPLATE as $look ) {
			if ( preg_match_all( $look, $plain, $m ) ) {
				$forgot = array_merge( $forgot, array_map( 'trim', $m[0] ) );
			}
		}
		$names = array();
		foreach ( self::names( $text ) as $n ) {
			// A template says "ABC Sdn Bhd". That is a point of its own.
			if ( ! preg_match( self::PROVIDERS, $n['name'] ) && ! preg_match( '~^(?:ABC|XYZ|X{3,}|Company Name|Your Company)\b~i', $n['name'] ) ) {
				$names[] = $n['name'];
			}
		}
		preg_match_all( '~\b(?:[A-Z][\w&\'-]{1,40} ){1,5}(?:Pte\.? ?Ltd|Pty\.? ?Ltd|Ltd|Limited|LLC|Inc|GmbH)\b~u', $text, $m );
		foreach ( array_count_values( $m[0] ) as $name => $n ) {
			// Many policies name a company from abroad that gets data. Only one that comes again and again can be the owner of the text.
			if ( $n > 1 && ! preg_match( self::PROVIDERS, $name ) ) {
				$names[] = $name;
			}
		}
		preg_match_all( '~(?<![\w.+-])[\w.+-]{1,64}@((?:[\w-]{1,63}\.){1,5}[a-z]{2,24})~i', $plain, $m );
		$mails = preg_grep( '~^(?:gmail|yahoo|hotmail|outlook|live|icloud|ymail|proton|example|domain|yourdomain|yourcompany|company)\.|\.gov\.my$|(?:google|facebook)\.com$~i', array_unique( array_map( 'strtolower', $m[1] ) ), PREG_GREP_INVERT );
		$named = array();
		$bare  = self::cut( array( '~\bhttps?://\S+|\bwww\.\S+~i' ), $text ); // "advertise.bingads.microsoft.com" does not name Clarity.
		foreach ( GuardNgin_Law_Page::TRACKERS as $name => $look ) {
			if ( 0 !== preg_match( $look[1], $bare ) ) {
				$named[] = $name;
			}
		}
		return array(
			'langs'    => GuardNgin_Law_Page::languages( $text ),
			'missing'  => $missing,
			'auto'     => $auto,
			'asked'    => array_keys( array_filter( self::ASKED, static function ( $look ) use ( $say ) {
				return 0 !== preg_match( $look, $say );
			} ) ),
			'far'      => $far,
			'template' => array_slice( array_values( array_unique( $forgot ) ), 0, 6 ),
			'names'    => array_slice( array_values( array_unique( $names ) ), 0, 6 ),
			'mails'    => array_slice( array_values( $mails ), 0, 4 ),
			'named'    => $named,
			'date'     => 1 === preg_match( '~\b(?:updated|last update|revised|revision|modified|effective|amended|dated?)\b[^\n]{0,40}\b(?:19|20)\d\d|\bas (?:of|at)\b[^\n]{0,20}\b20\d\d|(?:kemas ?kini|berkuat ?kuasa|tarikh)[^\n]{0,40}\b20\d\d|(?:更新|生效|修订|修訂)[^\n]{0,20}20\d\d|20\d\d ?年[^\n]{0,20}(?:更新|生效|修订)~iu', $text ),
			'user'     => preg_match( '~\bdata users?\b|\bpengguna data\b~i', $text ) && ! preg_match( '~\bdata controllers?\b|\bpengawal data\b~i', $text ),
			'long'     => (int) preg_match_all( '~[a-z\d]{2,}~i', $text ) + (int) ( preg_match_all( '~\p{Han}~u', $text ) / 2 ),
			'sum'      => GuardNgin_Law_Page::sum( $text ),
			'seen'     => self::bare( $text ),
		);
	}

	/**
	 * Words of a name that say whose it is, in small letters.
	 *
	 * @param string $name Name of a company, a title or a text.
	 * @return array
	 */
	private static function marks( $name ) {
		return preg_match_all( '~[\p{L}\p{N}]{3,}~u', GuardNgin_Law_Page::low( $name ), $m ) ? array_values( array_diff( array_unique( $m[0] ), self::PLAIN ) ) : array();
	}

	/**
	 * The words that a policy uses, as a row of short sums. Only for the question whether it knows the name of the company: no text of
	 * a client is kept.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function bare( $text ) {
		$out = '';
		foreach ( array_slice( self::marks( $text ), 0, 900 ) as $word ) {
			$out .= substr( md5( $word ), 0, 4 );
		}
		return $out;
	}

	/**
	 * Is one of these words in it?
	 *
	 * @param array  $marks From marks().
	 * @param string $bare  From bare().
	 * @return bool
	 */
	private static function has( $marks, $bare ) {
		$all = str_split( $bare . '    ', 4 );
		foreach ( $marks as $word ) {
			if ( in_array( substr( md5( $word ), 0, 4 ), $all, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * All points for a website.
	 *
	 * @param array $pages Facts of the pages that were opened, each with url, is, and what facts() gives.
	 * @param array $site  title, host, sells (people can buy here, or nobody knows), sure (they can for sure), policy (code and url of
	 *                     one that does not open, away = address of one that is no page here, none = one gave no answer, draft = the
	 *                     one of WordPress is not published).
	 * @return array Items. One that a person can answer has sum: it changes when the text of the page does.
	 */
	public static function judge( $pages, $site ) {
		if ( ! empty( $site['policy']['none'] ) ) {
			foreach ( $pages as $n => $p ) {
				unset( $pages[ $n ]['policy'] ); // Only half of it is known.
			}
		}
		$out = array_merge( self::say_company( $pages ), self::say_policy( $pages, $site ), self::say_forms( $pages ), self::say_tracking( $pages ) );
		$out = $site['sells'] ? array_merge( $out, self::say_shop( $pages, ! empty( $site['sure'] ) ) ) : $out;
		foreach ( $out as $n => $item ) {
			$out[ $n ]['detail'] = rtrim( $item['detail'] );
		}
		return $out;
	}

	/**
	 * Addresses of pages without the name of the website.
	 *
	 * @param array $pages Pages.
	 * @return string
	 */
	private static function where( $pages ) {
		return GuardNgin_Tools::join( array_map( static function ( $p ) {
			$path = (string) wp_parse_url( $p['url'], PHP_URL_PATH );
			return in_array( 'home', $p['is'], true ) ? 'home page' : rawurldecode( $path );
		}, $pages ), 6 );
	}

	/**
	 * One fact of the home page.
	 *
	 * @param array  $pages Pages.
	 * @param string $field Field of facts().
	 * @return mixed Null: it was not opened.
	 */
	private static function home( $pages, $field ) {
		foreach ( $pages as $p ) {
			if ( in_array( 'home', $p['is'], true ) ) {
				return $p[ $field ];
			}
		}
		return null;
	}

	/**
	 * Names of companies in a sentence, each once: "KEDAI TEH SDN BHD" and "Kedai Teh Sdn. Bhd." are the same. "Sdn. Bhd." has its
	 * own full stop.
	 *
	 * @param array $names Names.
	 * @param int   $max   This many.
	 * @return string
	 */
	private static function listed( $names, $max ) {
		$once = array();
		foreach ( $names as $name ) {
			$once += array( preg_replace( '~[\s.,]+~u', '', GuardNgin_Law_Page::low( $name ) ) => $name );
		}
		return rtrim( GuardNgin_Tools::join( $once, $max ), '.' );
	}

	/**
	 * What belongs to an answer of a person: it ends when one of these changes.
	 *
	 * @param mixed ...$what Sums and findings.
	 * @return array sum.
	 */
	private static function until( ...$what ) {
		return array( 'sum' => md5( (string) wp_json_encode( $what ) ) );
	}

	/**
	 * One field of the policies of all pages.
	 *
	 * @param array  $pages Pages with a policy.
	 * @param string $field Field of policy().
	 * @return array
	 */
	private static function each_policy( $pages, $field ) {
		return array_column( array_column( $pages, 'policy' ), $field );
	}

	/**
	 * Name and number of the company.
	 *
	 * @param array $pages Pages.
	 * @return array Items.
	 */
	private static function say_company( $pages ) {
		$t     = 'GuardNgin_Tools';
		$ok    = 0;
		$bad   = array();
		$old   = array();
		$bare  = array();
		$names = array();
		$types = array();
		$some  = false;
		foreach ( $pages as $p ) {
			$c       = $p['company'];
			$names   = array_merge( $names, $c['names'] );
			$types[] = $c['type'];
			$some    = $some || 'none' !== $c['number'];
			if ( 'wrong' === $c['number'] ) {
				$bad[ $c['shown'] ] = $c['shown'];
			} elseif ( 'old' === $c['number'] && $c['names'] ) {
				$old[ $c['shown'] ] = $c['shown'];
			} elseif ( 'ok' === $c['number'] && $c['names'] ) {
				++$ok;
			} else {
				$bare[] = $p;
			}
		}
		$foot     = self::home( $pages, 'foot' );
		$names    = array_values( array_unique( $names ) );
		$types    = array_values( array_unique( array_filter( $types ) ) );
		$pictures = max( array_merge( array( 0 ), array_column( $pages, 'pictures' ) ) );
		$look     = $pictures ? 'There are images in the footer (' . $pictures . '). GuardNgin cannot read text in an image, so look yourself. ' : '';
		$seen     = 'Pages that were opened: ' . count( $pages ) . ' (' . self::where( $pages ) . '). ';
		$law      = 'The Companies Act 2016, section 30(2), asks for name and registration number on the website of a Sdn Bhd or Bhd, and the LLP Act 2012, section 20(3), for those of a PLT. ';
		$sole     = 'Is it a sole proprietor? That one does not have to show its number. ';
		$out      = array();
		if ( $bad ) {
			$out[] = $t::item( 'law-number', 'ask', 'The company number does not look right', 'Found: ' . $t::join( $bad, 3 ) . '. The number of SSM has 12 digits: the year, then 01 for a company, 02 for a foreign company, 03 for a business or 04 for a PLT, then 6 digits. The old one has a letter at its end. Both together: 201901000005 (1312525-A). Look at the certificate of the company, and never guess a number.' ) + self::until( $bad, $foot ) + self::TEAM;
		} elseif ( $old && ! $ok ) {
			$out[] = $t::tip( 'law-number-old', 'Only the old company number is shown', 'Found: ' . $t::join( $old, 3 ) . '. Since October 2019 SSM gives a number of 12 digits, and shows the old one in brackets behind it: 201901000005 (1312525-A). Put the new one in front of it, in the footer.', 'Your website shows only the old registration number of your company. SSM now uses a new one with 12 digits. Put it in front of the old one, in the footer. It is on the certificate of SSM.' );
		}
		if ( ! $names && array( 'business' ) === $types ) {
			$out[] = $t::item( 'law-company', 'info', 'This looks like a business, not a company', 'It looks like a sole proprietor or a partnership. The two laws about name and number on a website speak of companies and PLT. Is there a Sdn Bhd, a Bhd or a PLT behind it? Then its name and number were not found. ' . $seen );
		} elseif ( ! $names && $some ) {
			$out[] = $t::item( 'law-company', 'ask', 'Company name: not found', 'There is a registration number, but no name with Sdn Bhd, Bhd or PLT was found. A brand is not the name of the company. ' . $look . $law . $sole . $seen . 'Corrected already? Clear the page cache and check again.' ) + self::until( 'name', $foot ) + self::TEAM;
		} elseif ( ! $names ) {
			$out[] = $t::item( 'law-company', 'ask', 'Company name and number: not found', 'No name with Sdn Bhd, Bhd or PLT was found. A brand is not the name of the company. ' . $look . $law . $sole . $seen . 'Corrected already? Clear the page cache and check again.' ) + self::until( 'both', $foot ) + self::TEAM;
		} elseif ( ! $some ) {
			$out[] = $t::item( 'law-company', 'ask', 'Company number: not found', 'Found: ' . self::listed( $names, 3 ) . '. Its number was not found. ' . $look . $law . $seen . 'Corrected already? Clear the page cache and check again.' ) + self::until( 'number', $foot ) + self::TEAM;
		} elseif ( ( $ok || $old ) && $bare ) {
			$out[] = $t::item( 'law-company', 'ask', 'Company name and number: not found on some pages: ' . count( $bare ), 'They were not found on: ' . self::where( $bare ) . '. ' . $look . 'Advice: put them in the footer of every page, so that visitors see them on whichever page they come in. ' . $seen ) + self::until( 'pages', count( $bare ), $foot ) + self::TEAM;
		} elseif ( $ok || $old ) {
			$out[] = $t::item( 'law-company', 'ok', 'Company name and number were found on every page that was opened', self::listed( $names, 3 ) . '. ' . $seen . 'Did the company change its name in the last 12 months? Then the old name belongs there too.' );
		}
		return $out;
	}

	/**
	 * The privacy policy.
	 *
	 * @param array $pages Pages.
	 * @param array $site  See judge().
	 * @return array Items.
	 */
	private static function say_policy( $pages, $site ) {
		$t   = 'GuardNgin_Tools';
		$law = 'The Personal Data Protection Act 2010 asks for a notice to everybody whose data is collected. ';
		if ( ! empty( $site['policy']['none'] ) ) {
			return array(); // One of them gave no answer. The check itself says so.
		}
		$all = array_values( array_filter( $pages, static function ( $p ) {
			return isset( $p['policy'] );
		} ) );
		if ( ! $all ) {
			$foot = self::home( $pages, 'foot' );
			if ( ! empty( $site['policy']['code'] ) ) {
				return array( $t::item( 'law-policy-closed', 'ask', 'The privacy policy does not open', 'The page answers ' . $site['policy']['code'] . ': ' . $site['policy']['url'] . '. Look at Pages: is it a draft, or in the trash?' ) + self::until( 'closed', $site['policy']['code'], $foot ) );
			}
			if ( ! empty( $site['policy']['away'] ) ) {
				return array( $t::item( 'law-policy', 'info', 'The privacy policy is no page of this website', 'The link goes to a file or to another website: ' . $site['policy']['away'] . '. GuardNgin does not read it. Look yourself whether it belongs to your company, and is there in Bahasa Malaysia and in English.' ) + array( 'unknown' => 'never' ) );
			}
			return array( $t::item( 'law-policy', 'ask', 'Privacy policy: not found', ( empty( $site['policy']['draft'] ) ? '' : 'The page that is set at Settings > Privacy is not published, so nobody sees it. ' ) . 'On the pages that were opened there is no link to one: ' . self::where( $pages ) . '. GuardNgin does not know every page. ' . $law . 'There is none? Write one, and let a lawyer check it. One page with Bahasa Malaysia and English is enough. A text of another company does not fit.' ) + self::until( 'none', $foot ) + self::TEAM );
		}
		$sums = self::each_policy( $all, 'sum' );
		sort( $sums );
		$at = 'Read: ' . self::where( $all ) . '. ';
		if ( array_sum( self::each_policy( $all, 'long' ) ) < 60 ) {
			return array( $t::item( 'law-policy', 'ask', 'The privacy policy has almost no text', $at . 'Perhaps the text is an image, or it comes only in a browser. GuardNgin cannot read that. Then say that it is all right. ' . $law ) + self::until( 'short', $sums ) + self::TEAM );
		}
		$out  = array( $t::item( 'law-policy', 'ok', 'A privacy policy was found', $at . ( array_filter( self::each_policy( $all, 'date' ) ) ? '' : 'A date was not found in it. The guidelines of the Commissioner want to see since when it counts. ' ) . ( array_filter( self::each_policy( $all, 'user' ) ) ? 'It says "data user". Since April 2025 the law says "data controller". ' : '' ) ) );
		if ( false === self::home( $pages, 'linked' ) ) {
			$out[] = $t::item( 'law-policy-link', 'ask', 'Link to the privacy policy: not found in the footer', $at . 'Advice: a link at the end of every page, so that visitors find the policy before they give their data. The footer has a menu? Add the page there at Appearance > Menus, or at Appearance > Editor when the theme has no menus.' ) + self::until( 'link', self::home( $pages, 'foot' ) );
		}
		$langs = array_merge( array(), ...self::each_policy( $all, 'langs' ) );
		$no    = array_values( array_diff( array( 'ms', 'en' ), $langs ) );
		if ( $no ) {
			$widget = array_filter( self::each_policy( $all, 'widget' ) ) ? 'The website has a button that translates pages in the browser. A machine makes that text, and nobody has read it. ' : '';
			$words  = array( 'ms' => 'Bahasa Malaysia', 'en' => 'English' );
			$out[]  = $t::item( 'law-policy-language', 'ask', 'Privacy policy, not found in: ' . implode( ' and ', array_intersect_key( $words, array_flip( $no ) ) ), $at . 'Section 7(3) of the Personal Data Protection Act 2010 asks for the notice in the national language and in English. One page with both is enough, for example with a button that changes the language. No second page is needed, and more languages can stand beside them. ' . $widget . 'Is there a second page already that GuardNgin did not find? Link the two pages to each other. A language is missing? Add it, and let a lawyer check it.' ) + self::until( $no, $sums ) + self::TEAM;
		} else {
			$out[] = $t::item( 'law-policy-language', 'ok', 'The privacy policy was found in Bahasa Malaysia and in English', $at );
		}
		// What one language says, the other one does not have to say for this look.
		$missing = array_keys( self::PARTS );
		foreach ( self::each_policy( $all, 'missing' ) as $list ) {
			$missing = array_values( array_intersect( $missing, $list ) );
		}
		// A shop asks for a name in its checkout. What a form of another service asks for, nobody can see.
		$why = '';
		if ( ! $site['sells'] && ! array_filter( array_column( $pages, 'frames' ) ) ) {
			$asks = array_unique( array_merge( array(), ...array_column( array_merge( array(), ...array_column( $pages, 'forms' ) ), 'asks' ) ) );
			$auto = array();
			if ( ! $asks ) {
				// Nobody types anything in here. So cookies and technical data are all that is collected.
				$auto = array_intersect( $missing, array_merge( array(), ...self::each_policy( $all, 'auto' ) ) );
				$why  = 'No form that asks for personal data was found, so what the text says about cookies and technical data counts here. ';
			} elseif ( ! in_array( 'name', $asks, true ) && ! array_diff( $asks, array_merge( array(), ...self::each_policy( $all, 'asked' ) ) ) ) {
				$auto = array_intersect( $missing, array( 'data' ) );
				$why  = 'No form that was found asks for a name, so the text does not have to speak of one. ';
			}
			$missing = array_values( array_diff( $missing, $auto ) );
			$why     = $auto ? $why : '';
		}
		if ( $missing ) {
			$say = array();
			$far = array_merge( array(), ...self::each_policy( $all, 'far' ) );
			foreach ( $missing as $name ) {
				$say[] = self::PARTS[ $name ][0] . ( in_array( $name, $far, true ) ? ' (the text says it only to people in Europe or another country)' : '' );
			}
			$out[] = $t::item( 'law-policy-parts', 'ask', 'Parts not found in the privacy policy: ' . count( $missing ), 'Please look for: ' . implode( ', ', $say ) . '. ' . $at . $why . 'Section 7(1) of the Personal Data Protection Act 2010 lists them. GuardNgin looks for common words, and the text can say the same in another way.' ) + self::until( $missing, $sums ) + self::TEAM;
		} else {
			$out[] = $t::item( 'law-policy-parts', 'ok', 'Words for every part of the notice were found in the privacy policy', $at . $why . 'GuardNgin looks only for common words. Whether the text is right, only you or a lawyer can say.' );
		}
		$template = array_values( array_unique( array_merge( array(), ...self::each_policy( $all, 'template' ) ) ) );
		if ( $template ) {
			$out[] = $t::item( 'law-policy-template', 'ask', 'Words of a template in the privacy policy: ' . count( $template ), 'Found: ' . $t::join( $template, 6 ) . '. ' . $at ) + self::until( $template, $sums );
		}
		$alien = self::alien( $all, $pages, $site );
		if ( $alien ) {
			$out[] = $t::item( 'law-policy-name', 'ask', 'The privacy policy seems to belong to somebody else', $alien . $at . 'Was the text copied from another website? Then more in it can be wrong.' ) + self::until( $alien, $sums ) + self::TEAM;
		}
		return $out;
	}

	/**
	 * Does the policy speak in the name of somebody else?
	 *
	 * @param array $all   Pages with a policy.
	 * @param array $pages All pages.
	 * @param array $site  title, host.
	 * @return string What was found. Empty = nothing.
	 */
	private static function alien( $all, $pages, $site ) {
		$own   = array_values( array_unique( array_merge( array(), ...array_column( array_column( $pages, 'company' ), 'names' ) ) ) );
		$host  = (string) preg_replace( '~^www\.|\.(?:(?:com|net|org|co|gov|edu)\.)?[a-z]{2,}$~', '', strtolower( $site['host'] ) );
		$marks = self::marks( implode( ' ', $own ) . ' ' . $site['title'] . ' ' . $host );
		if ( ! $marks ) {
			return ''; // Nobody knows whose website this is.
		}
		$glued = str_replace( array( '-', '.' ), '', $host ) . ' ' . implode( '', self::marks( implode( ' ', $own ) ) ) . ' ' . implode( '', self::marks( $site['title'] ) );
		$ours  = static function ( $name ) use ( $marks, $glued ) {
			$words = self::marks( str_replace( array( '.', '-' ), ' ', $name ) );
			foreach ( $words as $word ) {
				if ( in_array( $word, $marks, true ) || ( strlen( $word ) > 3 && false !== strpos( $glued, $word ) ) ) {
					return true;
				}
			}
			foreach ( $marks as $mark ) {
				if ( strlen( $mark ) > 3 && false !== strpos( implode( '', $words ), $mark ) ) {
					return true;
				}
			}
			return ! $words;
		};
		foreach ( $all as $p ) {
			$names = $p['policy']['names'];
			// It can name others who get data. It is of somebody else when its own company is not in it at all.
			if ( $names && ! array_filter( $names, $ours ) && ! self::has( $own ? self::marks( implode( ' ', $own ) ) : $marks, $p['policy']['seen'] ) ) {
				return 'Its text names: ' . self::listed( $names, 3 ) . '. ' . ( $own ? 'The website belongs to: ' . self::listed( $own, 2 ) . '. ' : '' );
			}
			$mails = $p['policy']['mails'];
			if ( $mails && ! array_filter( $mails, $ours ) ) {
				return 'The only email address in it is one at ' . GuardNgin_Tools::join( $mails, 3 ) . '. Does it belong to you? Then say that it is all right. ';
			}
		}
		return '';
	}

	/**
	 * Forms.
	 *
	 * @param array $pages Pages.
	 * @return array Items.
	 */
	private static function say_forms( $pages ) {
		$t      = 'GuardNgin_Tools';
		$seen   = array();
		$bad    = array();
		$near   = array();
		$frames = array();
		foreach ( $pages as $p ) {
			$frames = array_merge( $frames, $p['frames'] );
			foreach ( $p['forms'] as $f ) {
				// The same form on more pages is one form. Divi keeps a copy of it in every page, so all places are named.
				if ( ! $f['privacy'] ) {
					$bad[ $f['sum'] ][ $f['foot'] ? 'footer' : self::where( array( $p ) ) ] = $f['kind'];
					$near[] = $f['near'];
				}
				$seen[ $f['sum'] ] = true;
			}
		}
		$frames = array_unique( $frames );
		$more   = $frames ? ' There is also a form of another service: ' . implode( ', ', $frames ) . '. GuardNgin cannot read that one, so look yourself.' : '';
		if ( $bad ) {
			// An answer ends when the form changes, and also when the text beside it does.
			$sums = array_unique( array_merge( array_map( 'strval', array_keys( $bad ) ), $near ) );
			sort( $sums );
			$list = array();
			foreach ( $bad as $places ) {
				$list[] = reset( $places ) . ' (' . $t::join( array_keys( $places ), 4 ) . ')';
			}
			foreach ( array_count_values( $list ) as $one => $n ) {
				$list[ $one ] = $one . ( $n > 1 ? ', ' . $n . ' forms' : '' );
			}
			$list = array_filter( $list, 'is_string', ARRAY_FILTER_USE_KEY );
			return array( $t::item( 'law-forms', 'ask', 'Forms where no word about privacy was found: ' . count( $bad ), 'They ask for a name, a phone number or an email address: ' . $t::join( $list, 5 ) . '. Advice: one sentence with a link to the privacy policy beside the button, for example "Privacy Policy: how your data is used".' . $more ) + self::until( $sums ) + self::TEAM );
		}
		if ( $seen ) {
			return array( $t::item( 'law-forms', 'ok', 'Every form that was found has a word about privacy', 'Forms: ' . count( $seen ) . '. Pages that were opened: ' . self::where( $pages ) . '.' . $more ) );
		}
		return array( $t::item( 'law-forms', 'info', 'No form that asks for personal data was found', 'Pages that were opened: ' . self::where( $pages ) . '.' . $more ) );
	}

	/**
	 * Services that follow visitors.
	 *
	 * @param array $pages Pages.
	 * @return array Items.
	 */
	private static function say_tracking( $pages ) {
		$t     = 'GuardNgin_Tools';
		$found = array_values( array_unique( array_merge( array(), ...array_column( $pages, 'trackers' ) ) ) );
		$with  = array_column( $pages, 'policy' );
		$tag   = in_array( 'Google Tag Manager', $found, true ) ? ' Google Tag Manager can load more services. GuardNgin sees only what stands in the page.' : '';
		if ( ! $found ) {
			return array( $t::item( 'law-tracking', 'info', 'No service that follows visitors was found', 'GuardNgin knows ' . count( GuardNgin_Law_Page::TRACKERS ) . ' of them, such as Google Analytics and Meta Pixel. It looks in the text of the page and not in what a script loads later.' ) );
		}
		if ( ! $with ) {
			return array( $t::item( 'law-tracking', 'info', 'Services that follow visitors: ' . count( $found ), implode( ', ', $found ) . '. The guidelines of the Commissioner want the privacy policy to name them. GuardNgin has read none here.' . $tag ) );
		}
		$no = array_values( array_diff( $found, array_merge( array(), ...array_column( $with, 'named' ) ) ) );
		if ( ! $no ) {
			return array( $t::item( 'law-tracking', 'ok', 'The privacy policy names every service that was found', implode( ', ', $found ) . '.' . $tag ) );
		}
		$sums = array_column( $with, 'sum' );
		sort( $sums );
		sort( $no );
		return array( $t::item( 'law-tracking', 'ask', 'Services that follow visitors, not found in the privacy policy: ' . count( $no ), 'Found on the website: ' . implode( ', ', $no ) . '. The guidelines of the Commissioner want the notice to list cookies and such services. Do you not use one any more? Then it can go from the website.' . $tag ) + self::until( $no, $sums ) + self::TEAM );
	}

	/**
	 * What a shop has to say before somebody buys.
	 *
	 * @param array $pages Pages.
	 * @param bool  $sure  Is it a shop for sure? Then it is one also when no button was found on its product (lane sells).
	 * @return array Items.
	 */
	private static function say_shop( $pages, $sure ) {
		$t    = 'GuardNgin_Tools';
		$shop = array_values( array_filter( $pages, static function ( $p ) {
			return isset( $p['shop'] );
		} ) );
		$buy  = array_filter( $shop, static function ( $p ) {
			return in_array( 'product', $p['is'], true ) && $p['buy'];
		} );
		if ( ! $buy && ! $sure ) {
			return array( $t::item( 'law-shop', 'info', 'No button to buy was found', 'On the product that was opened no button to buy it was found. So the points for shops were left out.' ) );
		}
		$has = array_merge( array(), ...array_column( $shop, 'shop' ) );
		$no  = array();
		foreach ( self::SHOP as $name => $look ) {
			if ( ! in_array( $name, $has, true ) ) {
				$no[] = $look[0];
			}
		}
		if ( ! in_array( 'terms', array_merge( array(), ...array_column( $shop, 'is' ) ), true ) ) {
			$no[] = 'terms and conditions';
		}
		// Not of the home page and the product: these change every week.
		$sums = array_column( array_filter( $shop, static function ( $p ) {
			return array_intersect( array( 'terms', 'delivery' ), $p['is'] );
		} ), 'words' );
		sort( $sums );
		$law  = 'The Consumer Protection (Electronic Trade Transactions) Regulations 2024 want people to see this before they buy. ';
		$self = 'GuardNgin does not open the cart and the checkout. Look there yourself: the full price with delivery and tax, how to correct an order, and a confirmation after it. ';
		$only = 'Does the shop sell only to companies? Then say that it is all right, and why. ';
		$seen = 'Pages that were opened: ' . self::where( $shop ) . '.';
		$out  = array(
			$no
				? $t::item( 'law-shop', 'ask', 'Not found on the pages of the shop: ' . count( $no ), 'Please look for: ' . implode( ', ', $no ) . '. ' . $law . $self . $only . $seen ) + self::until( $no, $sums ) + self::TEAM
				: $t::item( 'law-shop', 'ok', 'What people have to see before they buy was found', $self . $seen ),
		);
		if ( ! in_array( 'ms', array_merge( array(), ...array_column( $shop, 'langs' ) ), true ) ) {
			$out[] = $t::item( 'law-shop-language', 'ask', 'Shop: no text in Bahasa Malaysia was found', 'The regulations of 2024 want this in the national language: who sells, what it is, the full price, payment, terms and delivery. Other languages can stand beside it. ' . $only . $seen ) + self::until( 'ms', $sums ) + self::TEAM;
		}
		return $out;
	}
}
