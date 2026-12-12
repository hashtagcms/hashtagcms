<?php

$date = date('Y-m-d H:i:s');

return [
    array('static_module_content_id' => '3', 'title' => '测试', 'content' => '<section class="mt-10 mb-10 p-10 bg-modern-bg">
                    <div class="container mx-auto px-4 lg:px-12">
                        <div class="modern-card p-10">
                            <h2 class="text-xl font-bold text-modern-blue bg-blue-50/50 px-5 py-2.5 rounded-xl mb-6 inline-block tracking-tight">静态模块</h2>
                            <p class="text-lg text-slate-600 leading-relaxed font-medium">这是一个静态模块。它不需要视图：它的 HTML 来自 <code class="bg-blue-50 text-modern-blue px-2 py-0.5 rounded">static_module_contents</code> 表（后台的 Static Modules）。模块的 Data Handler 中填写内容的别名，这里是 <code class="bg-blue-50 text-modern-blue px-2 py-0.5 rounded">CONTENT_STATIC</code>，内容以当前语言显示。</p>
                        </div>
                    </div>
                  </section>', 'created_at' => $date, 'updated_at' => $date, 'deleted_at' => null),
];
