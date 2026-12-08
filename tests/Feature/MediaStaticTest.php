<?php

namespace Tests\Feature;

use App\Filament\Pages\HomeBanners;
use App\Filament\Resources\ServiceResource\Pages\CreateService;
use App\Models\Clinic;
use App\Models\GalleryItem;
use App\Models\Service;
use App\Models\User;
use App\Support\Media;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Archivos públicos servidos estáticos por nginx desde /storage (symlink public/storage), no por PHP.
 * /media/{path} (PublicMediaController) queda como respaldo para enlaces viejos.
 */
class MediaStaticTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    /** Base pública real del disco ("{APP_URL}/storage"). */
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Clinic::query()->orderBy('id')->firstOrFail();
        $this->base = config('filesystems.disks.public.url');
        // Disco falso, pero con la URL real del disco "public".
        Storage::fake('public', ['url' => $this->base]);
    }

    private function make(string $class, array $attributes)
    {
        $model = new $class($attributes);
        $model->clinic_id = $this->clinic->id;
        $model->save();

        return $model;
    }

    private function file(string $path, string $contents = 'contenido'): void
    {
        Storage::disk('public')->put($path, $contents);
    }

    public function test_el_disco_public_usa_storage_con_el_app_url(): void
    {
        $this->assertSame(rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage', $this->base);
        $this->assertSame($this->base.'/gallery/caso.jpg', Storage::disk('public')->url('gallery/caso.jpg'));
    }

    public function test_las_urls_publicas_de_imagenes_y_videos_son_storage(): void
    {
        foreach (['gallery/uno.jpg', 'gallery/dos.jpg', 'gallery/videos/clip.mp4'] as $path) {
            $this->file($path);
        }
        $this->make(GalleryItem::class, ['title' => 'Uno', 'type' => 'single', 'image_path' => 'gallery/uno.jpg', 'is_active' => true, 'is_featured' => true, 'sort_order' => 1]);
        $this->make(GalleryItem::class, ['title' => 'Dos', 'type' => 'single', 'image_path' => 'gallery/dos.jpg', 'is_active' => true, 'is_featured' => true, 'sort_order' => 2]);
        $this->make(GalleryItem::class, ['title' => 'Clip', 'type' => 'video', 'video_url' => 'gallery/videos/clip.mp4', 'is_active' => true, 'sort_order' => 3]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('src="'.$this->base.'/gallery/uno.jpg"', $html);
        $this->assertStringContainsString('src="'.$this->base.'/gallery/dos.jpg"', $html);
        // Video local: estático, con #t=0.1 (primer cuadro), preload=metadata y sin póster genérico.
        $this->assertMatchesRegularExpression(
            '#<video controls preload="metadata" playsinline\s*>\s*<source src="'.preg_quote($this->base.'/gallery/videos/clip.mp4#t=0.1', '#').'">#',
            $html
        );
        $this->assertStringNotContainsString('/media/', $html);
    }

    public function test_media_sigue_respondiendo_como_respaldo_con_range(): void
    {
        $this->file('gallery/viejo.jpg', 'abcdefghij');
        $this->file('gallery/videos/viejo.mp4', str_repeat('0123456789', 10));

        $this->get('/media/gallery/viejo.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->get('/media/gallery/videos/viejo.mp4', ['Range' => 'bytes=0-9'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-9/100');

        $this->get('/media/gallery/no-existe.jpg')->assertNotFound();
    }

    public function test_rutas_viejas_con_prefijo_se_resuelven_a_storage(): void
    {
        $this->file('gallery/antes.jpg');
        $this->file('gallery/videos/viejo.mp4');
        $expected = $this->base.'/gallery/antes.jpg';

        foreach (['gallery/antes.jpg', 'media/gallery/antes.jpg', 'storage/gallery/antes.jpg', '/media/gallery/antes.jpg'] as $stored) {
            $this->assertSame($expected, Media::url($stored), "Ruta guardada: {$stored}");
        }
        // URL absoluta vieja (con /media/ o /storage/) en un ajuste: se vuelve estática.
        $this->assertSame($expected, Media::resolve('https://dominio-anterior.test/media/gallery/antes.jpg'));
        $this->assertSame($expected, Media::resolve('https://dominio-anterior.test/storage/gallery/antes.jpg'));
        // URL externa: se deja igual.
        $this->assertSame('https://cdn.example.com/foto.jpg', Media::resolve('https://cdn.example.com/foto.jpg'));

        // En la base: imagen y videos guardados con prefijo o con URL /media/ del propio sitio.
        $this->make(GalleryItem::class, ['title' => 'Antes', 'type' => 'single', 'image_path' => 'media/gallery/antes.jpg', 'is_active' => true]);
        $prefixed = $this->make(GalleryItem::class, ['title' => 'Video viejo', 'type' => 'video', 'video_url' => 'media/gallery/videos/viejo.mp4', 'is_active' => true]);
        $absolute = $this->make(GalleryItem::class, ['title' => 'Video URL', 'type' => 'video', 'video_url' => 'https://dominio-anterior.test/media/gallery/videos/viejo.mp4', 'is_active' => true]);

        $this->assertSame($expected, Media::galleryImage(GalleryItem::query()->where('title', 'Antes')->first()));
        $this->assertSame($this->base.'/gallery/videos/viejo.mp4#t=0.1', Media::video($prefixed)['url']);
        $this->assertSame($this->base.'/gallery/videos/viejo.mp4#t=0.1', Media::video($absolute)['url']);
        $this->assertNull(Media::video($prefixed)['poster']);

        // URL /media/ de un archivo que ya no existe: se deja tal cual (el respaldo responderá 404).
        $missing = $this->make(GalleryItem::class, ['title' => 'Perdido', 'type' => 'video', 'video_url' => 'https://dominio-anterior.test/media/gallery/videos/perdido.mp4', 'is_active' => true]);
        $this->assertSame('https://dominio-anterior.test/media/gallery/videos/perdido.mp4', Media::video($missing)['url']);
    }

    public function test_videos_externos_no_cambian(): void
    {
        $youtube = $this->make(GalleryItem::class, ['title' => 'YT', 'type' => 'video', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'is_active' => true]);
        $mp4 = $this->make(GalleryItem::class, ['title' => 'CDN', 'type' => 'video', 'video_url' => 'https://cdn.example.com/clip.mp4', 'is_active' => true]);

        $this->assertTrue(Media::video($youtube)['is_iframe']);
        $this->assertSame('https://cdn.example.com/clip.mp4', Media::video($mp4)['url']);
        $this->assertNotNull(Media::video($mp4)['poster']);
    }

    public function test_banners_del_panel_y_logo_del_panel_usan_storage(): void
    {
        $this->file('branding/banners/promo.jpg');
        $this->file('branding/logo.png');
        $this->clinic->forceFill(['logo_path' => 'branding/logo.png'])->save();

        $this->assertSame($this->base.'/branding/banners/promo.jpg', (new HomeBanners)->getBannerUrl('branding/banners/promo.jpg'));
        $this->assertSame($this->base.'/branding/banners/promo.jpg', (new HomeBanners)->getBannerUrl('media/branding/banners/promo.jpg'));
        $this->assertNull((new HomeBanners)->getBannerUrl(null));

        $this->get('/admin/login')->assertOk()->assertSee($this->base.'/branding/logo.png', false)->assertDontSee('/media/branding', false);
    }

    public function test_la_imagen_de_servicio_se_redimensiona_y_tiene_limite_al_subir(): void
    {
        $this->actingAs(User::factory()->create(['clinic_id' => $this->clinic->id]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CreateService::class)->assertFormFieldExists('image_path', function (FileUpload $field): bool {
            return $field->getMaxSize() === 5120
                && (string) $field->getImageResizeTargetWidth() === '1000'
                && $field->getImageResizeMode() === 'contain'
                && $field->getImageResizeUpscale() === false;
        });
    }

    public function test_la_formula_imprimible_sigue_usando_media(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/PrescriptionPrintController.php'));

        $this->assertStringContainsString("route('media.public'", $source);
    }
}
