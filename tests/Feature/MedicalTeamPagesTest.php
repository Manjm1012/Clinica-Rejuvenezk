<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Equipo médico" solo con 2+ médicos activos. Con 0 o 1: el menú y el pie llevan a la galería,
 * /equipo-medico redirige a Quiénes somos (con el perfil del médico) y el sitemap la omite.
 * El diseño (menú, pie, hero y Quiénes somos) se revisó en navegador a 375, 768 y 1280 px.
 */
class MedicalTeamPagesTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Clinic::query()->orderBy('id')->firstOrFail();
    }

    private function doctor(array $attributes): Doctor
    {
        $doctor = new Doctor(['specialty' => 'Medicina estética', 'is_active' => true, ...$attributes]);
        $doctor->clinic_id = $this->clinic->id;
        $doctor->save();

        return $doctor;
    }

    /** Menú de escritorio, menú móvil y pie de página. */
    private function navs(string $html): array
    {
        preg_match('#<nav class="nav-links".*?</nav>#s', $html, $desktop);
        preg_match('#<nav class="mobile-nav-links".*?</nav>#s', $html, $mobile);
        preg_match('#<nav class="dk-footer-meta".*?</nav>#s', $html, $footer);

        return ['escritorio' => $desktop[0] ?? '', 'móvil' => $mobile[0] ?? '', 'pie' => $footer[0] ?? ''];
    }

    public function test_con_un_medico_el_menu_y_el_pie_dicen_galeria(): void
    {
        $this->doctor(['name' => 'Dra. Ruiz']);
        $this->doctor(['name' => 'Dr. Inactivo', 'is_active' => false]);

        foreach (['/', route('about'), route('contact')] as $url) {
            foreach ($this->navs($this->get($url)->assertOk()->getContent()) as $where => $nav) {
                $this->assertNotSame('', $nav, "Falta el menú {$where} en {$url}");
                $this->assertStringContainsString('href="'.route('results').'"', $nav);
                $this->assertStringContainsString('>Galería</a>', $nav, "Galería en el menú {$where} de {$url}");
                $this->assertStringNotContainsString('Equipo médico', $nav, "Sin Equipo médico en el menú {$where} de {$url}");
                $this->assertStringNotContainsString(route('team'), $nav);
            }
        }
    }

    public function test_galeria_queda_activa_en_resultados_en_escritorio_y_movil(): void
    {
        $this->doctor(['name' => 'Dra. Ruiz']);

        $html = $this->get(route('results'))->assertOk()->getContent();
        $active = '#<a href="'.preg_quote(route('results'), '#').'" class="is-active">Galería</a>#';

        $this->assertSame(2, preg_match_all($active, $html));
    }

    public function test_sin_medicos_tambien_redirige_y_muestra_galeria(): void
    {
        $this->get('/equipo-medico')->assertStatus(301)->assertRedirect(route('about'));
        $this->get('/')->assertOk()->assertSee('>Galería</a>', false)->assertDontSee('Equipo médico');
    }

    public function test_con_un_medico_equipo_medico_redirige_301_a_quienes_somos(): void
    {
        $this->doctor(['name' => 'Dra. Ruiz']);

        $this->get('/equipo-medico')->assertStatus(301)->assertRedirect('/quienes-somos');
    }

    public function test_con_un_medico_la_tarjeta_del_hero_no_es_enlace(): void
    {
        $this->doctor(['name' => 'Dra. Ruiz', 'professional_registration' => 'RM-555']);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<div\s+class="dk-doctor-chip">.*?Dra\. Ruiz.*?Registro profesional RM-555.*?</div>#s', $html);
        $this->assertDoesNotMatchRegularExpression('#<a\b[^>]*class="dk-doctor-chip"#', $html);
    }

    public function test_con_dos_medicos_se_mantiene_el_equipo(): void
    {
        $this->doctor(['name' => 'Dra. Ruiz', 'sort_order' => 1]);
        $this->doctor(['name' => 'Dr. Gómez', 'sort_order' => 2]);

        $html = $this->get('/')->assertOk()->getContent();
        foreach ($this->navs($html) as $where => $nav) {
            $this->assertStringContainsString('href="'.route('team').'"', $nav, "Equipo médico en el menú {$where}");
            $this->assertStringContainsString('Equipo médico</a>', $nav);
            $this->assertStringNotContainsString('>Galería</a>', $nav);
        }
        $this->assertMatchesRegularExpression('#<a\s+href="'.preg_quote(route('team'), '#').'"\s+class="dk-doctor-chip">#', $html);

        $this->get('/equipo-medico')->assertOk()
            ->assertSee('Dra. Ruiz')->assertSee('Dr. Gómez')
            ->assertSee('"@type":"Physician"', false);

        $about = $this->get(route('about'))->assertOk();
        $about->assertSee('Conoce al equipo médico →')->assertDontSee('dk-doctor-profile', false);

        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.route('team').'</loc>', false);
    }

    public function test_quienes_somos_muestra_el_perfil_completo_con_un_medico(): void
    {
        $bio = str_repeat('Formación en medicina estética facial y corporal con enfoque en resultados naturales. ', 8)
            ."\n\nSegundo párrafo de la biografía que termina en una frase única al final.";
        $doctor = $this->doctor([
            'name' => 'Dra. Ruiz',
            'specialty' => 'Dermatología estética',
            'subtitle' => 'Más de diez años acompañando pacientes',
            'bio' => $bio,
            'university' => 'Universidad de Antioquia',
            'professional_registration' => 'RM-555',
            'instagram_url' => 'https://instagram.com/draruiz',
        ]);
        foreach ([['Especialización en medicina estética', 'Universidad CES', 2015], ['Diplomado en toxina botulínica', null, null]] as $i => [$title, $institution, $year]) {
            $credential = new DoctorCredential(['doctor_id' => $doctor->id, 'type' => 'certificacion', 'title' => $title, 'institution' => $institution, 'year' => $year, 'sort_order' => $i]);
            $credential->clinic_id = $this->clinic->id;
            $credential->save();
        }

        $response = $this->get(route('about'))->assertOk();

        $this->assertGreaterThan(420, mb_strlen($bio));
        $response->assertSee('frase única al final.') // sin recortar a 420 caracteres
            ->assertSee('Más de diez años acompañando pacientes')
            ->assertSee('Dermatología estética')
            ->assertSee('Universidad de Antioquia')
            ->assertSee('Especialización en medicina estética · Universidad CES (2015)')
            ->assertSee('Diplomado en toxina botulínica')
            ->assertSee('Registro profesional: RM-555')
            ->assertSee('href="https://instagram.com/draruiz"', false)
            ->assertSee('"@type":"Physician"', false)
            ->assertDontSee('Conoce al equipo médico')
            ->assertDontSee(route('team'), false);
    }

    public function test_el_sitemap_omite_equipo_medico_con_un_medico(): void
    {
        $this->doctor(['name' => 'Dra. Ruiz']);

        $this->get('/sitemap.xml')->assertOk()
            ->assertDontSee('/equipo-medico', false)
            ->assertSee('<loc>'.route('about').'</loc>', false);
    }
}
