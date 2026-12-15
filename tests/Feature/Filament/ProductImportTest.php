<?php

declare(strict_types=1);

use App\Filament\Office\Resources\Products\Pages\ImportProducts;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Menu\ProductImport;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world();
    menu($this->world);
    $this->actingAs(User::factory()->forTenant($this->world->tenant)->create(['locale' => 'en']));
    Filament::setCurrentPanel(Filament::getPanel('office'));
    tenancy()->set($this->world->tenant->id);
});

function menuCsv(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('menu-mlob-dec.csv', "\xEF\xBB\xBF".implode("\n", [
        'Name,Khmer name,Category,Price',
        'Iced Milk Coffee,កាហ្វេទឹកដោះគោទឹកកក,Coffee,$1.75',
        'Matcha Latte,,Milk tea,2.50',
        'Taro Milk Tea,តែត្រាវទឹកដោះគោ,Milk tea,',
        'Iced Milk Coffee,កាហ្វេទឹកដោះគោទឹកកក,Coffee,1.75',
        'Iced latte,ឡាតេ,Coffee,3.50',
        'Lime Juice,ទឹកក្រូចឆ្មា,Juice,"1,25"',
    ]));
}

it('reads prices in dollars', function () {
    expect(ProductImport::price('$1.75'))->toBe(175)
        ->and(ProductImport::price('2'))->toBe(200)
        ->and(ProductImport::price('1,25'))->toBe(125)
        ->and(ProductImport::price('2.5'))->toBe(250)
        ->and(ProductImport::price('abc'))->toBeNull()
        ->and(ProductImport::price('-1'))->toBeNull()
        ->and(ProductImport::price('1.999'))->toBeNull();
});

it('imports a CSV in three steps, skipping the rows to fix', function () {
    $before = Product::query()->count();

    $page = Livewire::test(ImportProducts::class)
        ->set('file', menuCsv())
        ->assertSet('step', 2)
        ->assertSet('mapping', ['name_en' => 0, 'name_km' => 1, 'category' => 2, 'price' => 3, 'barcode' => null])
        ->call('review')
        ->assertSet('step', 3)
        ->assertSee('No Khmer name — English will show')
        ->assertSee('Price is missing')
        ->assertSee('Same name as row 2')
        ->assertSee('Already on your menu')
        ->assertSee('Import 3 items');

    expect(collect($page->instance()->reviewed())->countBy('status')->all())->toBe(['ready' => 2, 'check' => 1, 'fix' => 3]);

    $page->call('import')->assertRedirect();

    expect(Product::query()->count())->toBe($before + 3);
    $lime = Product::query()->get()->first(fn (Product $p) => $p->translate('name', 'en') === 'Lime Juice');
    $lime->load('category');
    expect($lime->price_usd_cents)->toBe(125)
        ->and($lime->category->translate('name', 'en'))->toBe('Juice')
        ->and(Category::query()->get()->filter(fn (Category $c) => $c->translate('name', 'en') === 'Milk tea'))->toHaveCount(1);
});

it('needs a name and a price column', function () {
    Livewire::test(ImportProducts::class)
        ->set('file', menuCsv())
        ->set('mapping.price', '')
        ->call('review')
        ->assertHasErrors('mapping.price')
        ->assertSet('step', 2);
});

it('says why a file cannot be read', function () {
    Livewire::test(ImportProducts::class)
        ->set('file', UploadedFile::fake()->createWithContent('empty.csv', "Name,Price\n"))
        ->assertHasErrors('file')
        ->assertSet('step', 1);
});
