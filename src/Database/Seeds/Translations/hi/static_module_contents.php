<?php

$date = date('Y-m-d H:i:s');

return [
    array('static_module_content_id' => '3', 'title' => 'परीक्षण', 'content' => '<section class="mt-10 mb-10 p-10 bg-modern-bg">
                    <div class="container mx-auto px-4 lg:px-12">
                        <div class="modern-card p-10">
                            <h2 class="text-xl font-bold text-modern-blue bg-blue-50/50 px-5 py-2.5 rounded-xl mb-6 inline-block tracking-tight">स्थैतिक मॉड्यूल</h2>
                            <p class="text-lg text-slate-600 leading-relaxed font-medium">यह एक स्थैतिक मॉड्यूल है। इसे किसी व्यू की ज़रूरत नहीं: इसका HTML <code class="bg-blue-50 text-modern-blue px-2 py-0.5 rounded">static_module_contents</code> टेबल (एडमिन में Static Modules) से आता है। मॉड्यूल के Data Handler में कंटेंट का alias होता है, यहाँ <code class="bg-blue-50 text-modern-blue px-2 py-0.5 rounded">CONTENT_STATIC</code>, और कंटेंट मौजूदा भाषा में दिखाया जाता है।</p>
                        </div>
                    </div>
                  </section>', 'created_at' => $date, 'updated_at' => $date, 'deleted_at' => null),
];
