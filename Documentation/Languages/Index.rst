.. _languages:

=========
Languages
=========

Backend, forms, status pages and mails speak English, German, Chinese and Hungarian. English is the source. Each label file
has its translations next to it: :file:`wizard.xlf`, :file:`de.wizard.xlf`, :file:`zh.wizard.xlf`,
:file:`hu.wizard.xlf`.

.. _languages-add:

Add a language
==============

French (`fr`) as an example:

#. Copy each :file:`Resources/Private/Language/<name>.xlf` to :file:`fr.<name>.xlf`, set `trgLang="fr"` and add a
   `<target>` to every unit. Do the same with :file:`Configuration/Sets/WebconNewsletter/labels.xlf`. Keep ids and
   placeholders. A segment counts as translated with `state="final"`.
#. Give every plural the forms the language has. French has `one` and `other`, Chinese only `other`.
#. Translate :file:`Resources/Private/Seed/SignupPages/en.yaml` (status pages) and
   :file:`Resources/Private/Seed/PowermailForm/en.yaml` (sample form) to :file:`fr.yaml`.
#. Add the code to :php:`MasterData::LANGUAGES`, and the settings `newsletter.texts.fr.*` and
   `newsletter.signup.doiTemplateId.fr` with their labels to the site set.
#. Add the sentence about deleting an account to
   :file:`Configuration/Sets/WebconNewsletterFemanager/setup.typoscript`.
#. Add the language with its plural forms to :file:`Tests/Unit/TranslationsTest.php`. The test then names every unit that
   is missing, empty, left in English, or has lost a placeholder.

To change single words in one project, use the language overrides of TYPO3 instead.

.. _languages-terms:

Terms
=====

One term for one thing, in every file. German texts address people with "Sie".

.. csv-table::
   :header: "English", "German", "Chinese", "Hungarian"
   :widths: 22, 26, 22, 30

   "issue", "Ausgabe", "期次", "lapszám"
   "item", "Beitrag", "条目", "elem"
   "hand-over", "Übergabe", "移交", "átadás"
   "master data", "Stammdaten", "主数据", "törzsadatok"
   "dry run", "Probelauf", "试运行", "próbafutás"
   "recipients", "Empfängerkreis", "收件人", "címzettek"
   "contacts (numbers)", "Kontakte", "联系人", "kapcsolatok"
   "approval", "Freigabe", "批准", "jóváhagyás"
   "transport", "Versandweg", "发送通道", "küldési mód"
   "preset", "Preset", "预设", "előbeállítás"
   "theme", "Theme", "主题样式", "arculat"
   "sender", "Absender", "发件人", "feladó"
   "preview text", "Vorschautext", "预览文本", "előnézeti szöveg"
   "check", "Prüfung", "检查", "ellenőrzés"
   "draft", "Entwurf", "草稿", "piszkozat"
   "test mail", "Testmail", "测试邮件", "tesztlevél"
   "testing inbox", "Testpostfach", "测试收件箱", "tesztpostafiók"
   "client tests", "Mailprogramm-Tests", "客户端测试", "levelezőprogram-tesztek"
   "consent", "Einwilligung", "同意", "hozzájárulás"
   "sign-up", "Anmeldung", "订阅", "feliratkozás"
   "unsubscribe", "abmelden", "退订", "leiratkozás"
   "double opt-in", "Double-Opt-in", "双重确认", "double opt-in"
   "schedule", "planen", "排期", "ütemezés"
   "law profile", "Rechtsprofil", "法律配置", "jogi profil"
   "disclosure", "Offenlegung", "信息披露", "közzététel"
   "media owner", "Medieninhaber", "媒体所有者", "médiatulajdonos"
   "tracking", "Tracking", "跟踪", "követés"
   "vault", "Tresor", "保险库", "széf"
   "standard texts", "Standardtexte", "标准文本", "standard szövegek"
   "segment", "Segment", "细分", "szegmens"
