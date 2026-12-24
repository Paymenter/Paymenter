<?php

namespace Tests\Feature\Admin;

use App\Admin\Resources\CategoryResource\Pages\CreateCategory;
use App\Admin\Resources\ProductResource\Pages\CreateProduct;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImageUploadTypeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role_id' => 1]));
        Filament::setCurrentPanel('admin');
    }

    public static function pages(): array
    {
        return [[CreateCategory::class], [CreateProduct::class]];
    }

    private function svg(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.domain)</script></svg>');
    }

    #[DataProvider('pages')]
    public function test_svg_images_are_refused(string $page): void
    {
        Livewire::test($page)
            ->fillForm(['image' => $this->svg()])
            ->call('create')
            ->assertHasFormErrors(['image']);
    }

    #[DataProvider('pages')]
    public function test_png_images_are_accepted(string $page): void
    {
        Livewire::test($page)
            ->fillForm(['image' => UploadedFile::fake()->image('logo.png')])
            ->call('create')
            ->assertHasNoFormErrors(['image']);
    }
}
