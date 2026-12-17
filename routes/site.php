<?php

use App\Http\Controllers\Site\BeforeAfterController;
use App\Http\Controllers\Site\BlogController;
use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\FaqController;
use App\Http\Controllers\Site\GalleryController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\PortfolioController;
use App\Http\Controllers\Site\ServiceController;
use Illuminate\Support\Facades\Route;

// Public site (web middleware). Loaded LAST: the final route is the CMS catch-all.
// Forms (/cerere-oferta, /programari, claim form, POST handlers) live in routes/forms.php;
// sitemap.xml / robots.txt / llms.txt belong to the SEO module.

Route::get('/', HomeController::class)->name('site.home');

Route::get('/servicii', [ServiceController::class, 'index'])->name('site.services.index');
Route::get('/servicii/{slug}', [ServiceController::class, 'show'])->name('site.services.show');

Route::get('/despre-noi', [PageController::class, 'named'])->defaults('slug', 'despre-noi')->name('site.about');
Route::get('/reparatii-prin-asigurare', [PageController::class, 'named'])->defaults('slug', 'reparatii-prin-asigurare')->name('site.insurance');
Route::get('/dosare-de-dauna', [PageController::class, 'named'])->defaults('slug', 'dosare-de-dauna')->name('site.claims');
Route::get('/solutii-pentru-companii', [PageController::class, 'named'])->defaults('slug', 'solutii-pentru-companii')->name('site.business');
Route::get('/flote-auto', [PageController::class, 'named'])->defaults('slug', 'flote-auto')->name('site.fleets');

Route::get('/portofoliu', [PortfolioController::class, 'index'])->name('site.portfolio.index');
Route::get('/portofoliu/{slug}', [PortfolioController::class, 'show'])->name('site.portfolio.show');
Route::get('/galerie-foto', GalleryController::class)->name('site.gallery');
Route::get('/inainte-si-dupa', BeforeAfterController::class)->name('site.before-after');

Route::get('/blog', [BlogController::class, 'index'])->name('site.blog.index');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('site.blog.show');

Route::get('/intrebari-frecvente', FaqController::class)->name('site.faq');
Route::get('/contact', ContactController::class)->name('site.contact');

// Any other published CMS page (legal pages included). Single segment only, so it never shadows /admin/*, /api/*, files, etc.
Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('site.page');
