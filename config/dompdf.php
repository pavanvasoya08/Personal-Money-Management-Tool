<?php

/*
| DomPDF hardening (D-18): PDFs are rendered only from the application's own Blade views in
| resources/views/exports. Remote resources, PHP and JavaScript are off, the only protocol allowed is data:,
| and file access is limited (chroot) to that views folder. Fonts are DomPDF's bundled DejaVu Sans, which
| has the ₹ sign.
*/

return [
    'show_warnings' => false,
    'public_path' => null,
    'convert_entities' => true,
    'pdfa' => ['enabled' => false],
    'options' => [
        'font_dir' => storage_path('fonts'),
        'font_cache' => storage_path('fonts'),
        'temp_dir' => sys_get_temp_dir(),
        'chroot' => resource_path('views/exports'),
        'allowed_protocols' => ['data://' => ['rules' => []]],
        'artifactPathValidation' => null,
        'log_output_file' => null,
        'enable_font_subsetting' => true,
        'pdf_backend' => 'CPDF',
        'default_media_type' => 'print',
        'default_paper_size' => 'a4',
        'default_paper_orientation' => 'portrait',
        'default_font' => 'DejaVu Sans',
        'dpi' => 96,
        'enable_php' => false,
        'enable_javascript' => false,
        'enable_remote' => false,
        'allowed_remote_hosts' => null,
        'font_height_ratio' => 1.1,
        'enable_html5_parser' => true,
    ],
];
