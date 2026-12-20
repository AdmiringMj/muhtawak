<?php
// ===== إعدادات محتواك — عبّها ولا تشاركها مع أحد =====
// مفتاح Claude من: https://platform.claude.com  (API Keys)
const ANTHROPIC_API_KEY = '';

// النماذج (غيّرها إذا تغيّرت الأسماء)
const CLAUDE_MODEL = 'claude-sonnet-5-5';      // للأقوى: claude-opus-5-5

// سقف الصرف الشهري على Claude بالدولار: السيرفر يوقف تلقائيًا قبل ما يوصله
const MONTHLY_BUDGET_USD = 20;
// أسعار Claude Sonnet 5.5 (دولار لكل مليون توكن) وسعر البحث الواحد
const PRICE_IN = 2.0; const PRICE_OUT = 10.0; const PRICE_CACHE_WRITE = 2.5; const PRICE_CACHE_READ = 0.2; const PRICE_SEARCH = 0.01;

// حماية الميزانية: حد لكل زائر بالساعة، وحد كلي باليوم
const CHAT_PER_HOUR  = 40;
const CHAT_PER_DAY_TOTAL  = 100;

// ===== واتساب (WhatsApp Business Platform / Cloud API) — اتركها فاضية لين تجهز =====
const WA_TOKEN        = '';   // Permanent access token
const WA_PHONE_ID     = '';   // Phone number ID
const WA_VERIFY_TOKEN = '';   // أي كلمة تختارها وتحطها نفسها في إعدادات الويبهوك
const WA_APP_SECRET   = '';   // App secret للتحقق من الرسائل
const GRAPH_VERSION   = 'v23.0';
