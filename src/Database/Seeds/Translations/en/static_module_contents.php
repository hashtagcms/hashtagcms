<?php

$date = date('Y-m-d H:i:s');

return [
    array('static_module_content_id' => '3', 'title' => 'test', 'content' => '<section class="mt-10 mb-10 p-10 bg-modern-bg">
                    <div class="container mx-auto px-4 lg:px-12">
                        <div class="modern-card p-10">
                            <h2 class="text-xl font-bold text-modern-blue bg-blue-50/50 px-5 py-2.5 rounded-xl mb-6 inline-block tracking-tight">Static Module</h2>
                            <p class="text-lg text-slate-600 leading-relaxed font-medium">This is a static module. It needs no view: its HTML comes from the <code class="bg-blue-50 text-modern-blue px-2 py-0.5 rounded">static_module_contents</code> table (Static Modules in the admin). The module\'s Data Handler holds the content\'s alias, here <code class="bg-blue-50 text-modern-blue px-2 py-0.5 rounded">CONTENT_STATIC</code>, and the content is shown in the current language.</p>
                        </div>
                    </div>
                 </section>', 'created_at' => $date, 'updated_at' => $date, 'deleted_at' => null),
];
