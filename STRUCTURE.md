# STRUCTURE.md

How I structure a Laravel project, and how to write each file in it.

Read from `github.com/MohamedMohsen318/Ecommerce` (Laravel 12, PHP 8.2). Every rule below is something that repo already does. When a new file does not fit a section, copy the nearest example instead of inventing a pattern.

The shape in one line: route → thin controller → one service per domain → form request for input → models split into relations and traits → enums as the source of truth → events for side effects → views by domain.

Code here is trimmed from that repo. Bodies are shortened; the shapes are real.

---

## Directory layout

```
app/
├── Console/Commands/       artisan commands
├── Enums/                  one backed enum per concept
├── Events/                 plain event classes
├── Http/
│   ├── Controllers/        customer controllers
│   │   └── Admin/          admin controllers, one per resource
│   ├── Middleware/
│   └── Requests/           form requests, mirrored by area
│       ├── Admin/
│       ├── Admin/Auth/
│       └── Auth/
├── Jobs/
├── Listeners/
├── Models/                 fillable + casts + use list only
│   ├── Relations/          <Model>Relations traits
│   └── Traits/             behaviour traits
├── Notifications/
├── Policies/
├── Providers/
└── Services/               customer services
    └── Admin/              admin-only services
database/
├── factories/
├── migrations/
│   └── tenant/             tenant-scoped migrations
└── seeders/
lang/
├── en/
└── ar/
resources/views/            one folder per domain, admin/<resource>/
routes/
├── tenant.php              all app routes
└── web.php
tests/
├── Concerns/               shared test helpers
├── Feature/                HTTP and service level
└── Unit/                   pure model logic
```

- Customer code sits at the top level of `Controllers`, `Services` and `Requests`. Admin code goes in an `Admin/` subfolder. There is no `User/` folder and no per-action split.
- One service per domain, not one per action.
- A file's folder answers "who uses this": `Admin/` means the admin panel only.
- Views mirror the controllers: `views/shop`, `views/cart`, `views/admin/items`.

---

## Controller

The controller takes validated data, calls one service method, loads what the view needs, and redirects. Nothing else.

```php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ItemRequest;
use App\Models\Item;
use App\Services\Admin\ItemService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ItemController extends Controller
{
    public function __construct(private ItemService $itemService) {}

    public function index(): View
    {
        return view('admin.items.index', [
            'items' => $this->itemService->paginate(),
        ]);
    }

    public function store(ItemRequest $request): RedirectResponse
    {
        $this->itemService->create($request->validated());

        return redirect()->route('admin.items.index')
            ->with('success', __('admin.item_created'));
    }

    public function update(ItemRequest $request, Item $item): RedirectResponse
    {
        $this->itemService->update($item, $request->validated());

        return redirect()->route('admin.items.index')
            ->with('success', __('admin.item_updated'));
    }
}
```

Rules:

- One service per domain, injected by constructor property promotion. More than one dependency goes multi-line and stays `protected`.
- Every action has a return type: `View`, `RedirectResponse`, or a union. No exceptions.
- Route-model binding in the signature: `update(ItemRequest $request, Item $item)`.
- The seven standard actions, plus extra actions named as verbs: `updateStatus`, `toggle`, `markAsRead`, `cancel`, `editVariants`.
- No query in a write path. No `DB::` anywhere under `app/Http`.
- Read-only lists may query the model directly in `create`/`edit`: `Category::query()->with('translations')->get()`.
- Data reaches the view as an explicit keyed array. Never `compact()`.
- Eager-load in the controller: `'item' => $item->load('translations', 'attributeTypes.values')`.
- Customer controllers authorize with `$this->authorize('cancel', $order)` and pass `'canCancel' => auth()->user()->can('cancel', $order)` to the view. Admin controllers hold no `authorize()` call; permission middleware on the route group does it.
- An ownership check a policy does not cover is `abort_unless($cartItem->cart_id === $cart->id, 404);`.
- A service failure becomes a field error:

```php
try {
    $this->categoryService->update($category, $request->validated());
} catch (\RuntimeException $e) {
    return back()->withErrors(['parent_id' => $e->getMessage()]);
}
```

---

## Service

A plain class. No interface, no repository, no DTO, no container binding. Laravel resolves it.

```php
namespace App\Services\Admin;

use App\Models\Item;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ItemService
{
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return Item::query()->with('category')->latest()->paginate($perPage);
    }

    public function create(array $data): Item
    {
        return DB::transaction(function () use ($data) {
            $item = Item::create($this->itemFields($data));

            $this->saveRelations($item, $data);

            return $item;
        });
    }

    public function update(Item $item, array $data): Item
    {
        return DB::transaction(function () use ($item, $data) {
            $item->update($this->itemFields($data));

            $this->saveRelations($item, $data);

            return $item;
        });
    }

    public function delete(Item $item): void
    {
        $item->delete();
    }

    protected function itemFields(array $data): array
    {
        return [
            'category_id' => $data['category_id'] ?? null,
            'price' => $data['price'],
            'stock' => $data['stock'],
            'sku' => $data['sku'] ?? null,
            'is_active' => $data['is_active'] ?? false,
        ];
    }
}
```

Rules:

- The CRUD quartet with concrete return types: `paginate(): LengthAwarePaginator`, `create(array $data): Model`, `update(Model $model, array $data): Model`, `delete(Model $model): void`.
- Input is always `array $data`, the form request's `validated()`. Never a DTO, never variadic arguments.
- Whitelist fields into an explicit array. Never spread `...$request->validated()`.
- Failure is `throw new \RuntimeException('message written for the user')`. No custom exception classes, no result objects. The one boolean is `AdminAuthService::login(): bool`, because a wrong password is not an error state.
- More than one write means `DB::transaction`, and the model is returned from inside the closure. A single write skips it.
- Money and stock paths lock the rows: `->lockForUpdate()`.
- A long flow is split into named steps that each return the value the next needs:

```php
$items = $this->lockItems($cart);
$variants = $this->lockVariants($cart);
[$subtotal, $orderItems] = $this->prepareOrderItems($cart, $items, $variants);
[$discount, $discountAmount] = $this->applyDiscount($discountCode, $subtotal, $userId);
$order = $this->createOrder($user, $items, $orderItems, $discountAmount);
```

- Steps are `protected`; only the entry point is `public`.
- Config is read through a small typed accessor, not inline: `pointsPerDollarEarned()` wrapping `config('loyalty.points_per_dollar_earned')`.
- A state machine is a class constant plus a guard that throws:

```php
private const TRANSITIONS = [
    'pending' => ['confirmed', 'cancelled'],
    'confirmed' => ['shipped', 'cancelled'],
];

public function allowedTransitions(Order $order): Collection
```

- Events dispatch from the service, after the transaction commits.

---

## Form request

```php
namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $item = $this->route('item');

        return [
            'category_id' => ['nullable', Rule::exists('categories', 'id')],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'sku' => ['nullable', 'string', 'max:100',
                Rule::unique('items', 'sku')->ignore($item?->id)],
            'is_active' => ['boolean'],
        ];
    }
}
```

Rules:

- `app/Http/Requests`, mirrored by area: `Admin/`, `Admin/Auth/`, `Auth/`, and the root for forms both sides use (`ProfileRequest`).
- One request per resource, used by both `store` and `update`. Read the bound model from the route and `ignore()` its id.
- `authorize(): bool { return true; }` in every request. Authorization never lives in a request.
- `rules()` returns an array of arrays. Never a pipe string.
- Use `Rule::exists`, `Rule::unique(...)->ignore()`, `Rule::in(Enum::values())`, `Rule::notIn([...])`, `Password::defaults()`, `new Enum(OrderStatus::class)`.
- Controllers read `$request->validated()` or one key: `$request->validated('variants', [])`.
- Every validated field gets used or dropped. Nothing arrives untyped in a service.

---

## Model

A model holds `$fillable`, `casts()`, and a `use` list. About 27 lines, and that is the whole file.

```php
namespace App\Models;

use App\Models\Relations\ItemRelations;
use App\Models\Traits\HasMedia;
use App\Models\Traits\HasTranslations;
use App\Models\Traits\ItemPricing;
use App\Models\Traits\ItemScopes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Item extends Model
{
    use HasFactory, HasMedia, HasTranslations, ItemPricing,
        ItemRelations, ItemScopes, SoftDeletes;

    protected $fillable = ['category_id', 'price', 'stock', 'sku', 'is_active'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
```

Rules:

- `casts()` is the method. Never the `$casts` property.
- Cast by class for enums (`'status' => OrderStatus::class`), `'decimal:2'` for money, `'boolean'` for flags, `'hashed'` for passwords.
- No queries, no logic, no accessors in the model file.
- Relations go in a `Relations` trait, behaviour in a `Traits` trait.
- Computed values are plain methods: `$item->effectivePrice()`, `$cart->subtotal()`, `$user->loyaltyPointsBalance()`. Never `getFooAttribute`.
- No observers, no global scopes. Use a scope in a trait.
- A static helper that belongs to the model stays on the model: `ItemVariant::hashFor(array $attributeValueIds): string`.

---

## Relation

```php
namespace App\Models\Relations;

use App\Models\Category;
use App\Models\ItemVariant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait ItemRelations
{
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ItemVariant::class);
    }
}
```

Rules:

- One trait per model, named exactly `<Model>Relations`, namespace `App\Models\Relations`, file `app/Models/Relations/<Model>Relations.php`.
- Every method is typed with its relation class.
- One or two relations may stay inline on the model. Past that, they move into the trait.

---

## Trait

```php
namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;

trait ItemScopes
{
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeInStock(Builder $query): void
    {
        $query->where('stock', '>', 0);
    }
}
```

```php
$items = Item::query()->active()->inStock()->paginate(12);
```

Rules:

- `app/Models/Traits`, one trait per concern, named for the capability: `HasMedia`, `HasTranslations`, `ItemPricing`, `ItemScopes`, `CategoryTree`, `DiscountLogic`, `FlashSaleLogic`, `CartPricing`.
- A trait exposes small methods the service or the view calls: `effectivePrice(): float`, `isValid(): bool`, `amountFor(float $subtotal): float`.
- Scopes are `public function scopeX(Builder $query): void` inside the trait.
- A static tree helper is allowed in the trait: `static tree(): Collection`.
- Nothing in a trait queries another model without a reason. Pricing and flags only.

---

## Enum

```php
namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    // ...

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
```

```php
enum RoleEnum: string
{
    case SuperAdmin = 'super-admin';
    case Support = 'support';

    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
```

Rules:

- `app/Enums`, backed string, PascalCase cases, snake_case or kebab-case values.
- Two helper kinds only: `label(): string` for display, `static values(): array` for validation and seeders. A bare enum is fine when it needs neither.
- The enum is the source of truth downstream: `Rule::in(RoleEnum::values())`, `new Enum(OrderStatus::class)`, `foreach (PermissionEnum::cases() as $permission)`, `AuthGuard::Admins->value`.

---

## Event and listener

```php
namespace App\Events;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

class OrderStatusChanged
{
    use Dispatchable;

    public function __construct(
        public Order $order,
        public OrderStatus $newStatus,
    ) {}
}
```

```php
class NotifyCustomerOfStatusChange
{
    public function handle(OrderStatusChanged $event): void
    {
        $event->order->user->notify(
            new OrderStatusUpdated($event->order, $event->newStatus)
        );
    }
}
```

```php
class SendOrderStatusChangedNotification implements ShouldQueue
{
    public int $tries = 3;

    public function __construct(private SlackNotifier $slack) {}

    public function handle(OrderStatusChanged $event): void
    {
        $this->slack->orderStatusChanged($event->order, $event->newStatus);
    }
}
```

```php
// AppServiceProvider::boot()
Event::listen(OrderStatusChanged::class, NotifyCustomerOfStatusChange::class);
Event::listen(OrderStatusChanged::class, SendOrderStatusChangedNotification::class);
```

Rules:

- Event name is `<Subject><PastTense>`. The class is `Dispatchable` plus promoted public properties, nothing else.
- Two listeners per event when both are needed: one synchronous for the in-app notification, one `implements ShouldQueue` with `public int $tries = 3;` for anything outside the app.
- Listener name is `<Verb><Object>`: `NotifyCustomerOfStatusChange`.
- Registration is explicit in `AppServiceProvider::boot()`. No auto-discovery, no `$listen` array.
- Listeners only notify. They never write business state.
- The service dispatches after the transaction commits, then returns `$order->fresh()`.
- A job resolves its dependency through `handle(SlackNotifier $slack)`.
- A console command uses a kebab-case `$signature`, a `$description`, `handle(): int` returning `self::SUCCESS`, and `$this->info()` for output.

---

## Policy

```php
namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->id === $order->user_id;
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->id === $order->user_id
            && $order->status === OrderStatus::Pending;
    }
}
```

Rules:

- `app/Policies`, `<Model>Policy`. `Order` → `OrderPolicy` and `Address` → `AddressPolicy` need no registration.
- A policy whose name does not match is registered in `AppServiceProvider::boot()`: `Gate::policy(ProductComment::class, CommentPolicy::class);`.
- One method per ability, and the ability name is the one the controller calls: `$this->authorize('cancel', $order)`.
- Admin abilities are permission names on the route group, not policy methods.
- A check too narrow for a policy is `abort_unless` in the controller.

---

## Migration

```php
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()
                ->constrained('categories')->nullOnDelete();
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('stock')->default(0);
            $table->string('sku')->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
```

Rules:

- Anonymous class, typed `up()` and `down()`.
- Readable foreign keys: `foreignId('category_id')->constrained('categories')->nullOnDelete()`.
- `decimal(10, 2)` for money, `unsignedInteger` for stock, nullable unique for a code like `sku`.
- `timestamps()` then `softDeletes()` last.
- Table names snake_case plural. Pivots are singular_singular: `flash_sale_items`, `item_variant_values`.
- Tenant tables go in `database/migrations/tenant/`.

---

## Factory

```php
namespace Database\Factories;

use App\Models\Category;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

class ItemFactory extends Factory
{
    protected $model = Item::class;

    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'price' => fake()->randomFloat(2, 10, 500),
            'stock' => fake()->numberBetween(0, 50),
            'sku' => fake()->unique()->bothify('SKU-####'),
            'is_active' => true,
        ];
    }
}
```

Rules:

- One factory per model, `protected $model` set, `definition(): array` with `fake()`.
- A foreign key gets a nested factory: `'category_id' => Category::factory()`.
- Seeders use `firstOrCreate` plus `syncPermissions`, and gate demo data on the environment:

```php
if (app()->environment('local')) {
    $this->call(CatalogSeeder::class);
}
```

---

## View

Folders by domain in lowercase, one level deep except admin: `auth/`, `cart/`, `checkout/`, `orders/`, `shop/`, `addresses/`, `wishlist/`, `notifications/`, `profile/`, `deals/`, `admin/<resource>/`, `layouts/`, `partials/`.

Three layouts only: `layouts/app` (customer), `layouts/admin` (admin shell), `layouts/admin-auth` (centred card for admin login and reset).

```blade
@extends('layouts.admin')

@section('title', __('admin.new_item'))

@section('content')
    <h2 class="mb-6 text-xl font-semibold">{{ __('admin.new_item') }}</h2>

    <form method="POST" action="{{ route('admin.items.store') }}"
          enctype="multipart/form-data">
        @include('admin.items.form')
    </form>
@endsection
```

The shared form partial opens with:

```blade
@csrf
@isset($item) @method('PUT') @endisset
```

One field, the same way everywhere:

```blade
<label for="category_id" class="block text-sm font-medium text-stone-700">
    {{ __('admin.category') }}
</label>

<select id="category_id" name="category_id" class="...">
    @foreach ($categories as $category)
        <option value="{{ $category->id }}"
            @selected(old('category_id', $item->category_id ?? null) == $category->id)>
            {{ $category->translate()?->name }}
        </option>
    @endforeach
</select>

@error('category_id')
<p class="mt-1 text-sm text-red-600">{{ $message }}</p>
@enderror
```

Rules:

- Every page: `@extends` plus exactly two sections, `title` and `content`. Nothing else.
- Admin create and edit are short wrappers around one shared form partial. The partial handles both by testing `@isset($item)`.
- Field markup is identical in every form: `label for`, `old('x', $model->x ?? null)`, `@selected` / `@checked`, one `@error` block per field.
- Views call model methods, never query: `$item->translate()?->name`, `$item->getFirstImageUrl()`.
- `@php` only for a local variable at the top of a block, never for logic.
- Shared navs are partials included from the layout: `@include('partials.user-nav')`. Their data comes from one view composer.
- UI strings go through `__()`, with snake_case keys grouped per feature in `lang/en` and `lang/ar`.
- RTL is handled once per layout:

```blade
<html lang="{{ app()->getLocale() }}"
      dir="{{ config('app.supported_locales.'.app()->getLocale().'.dir', 'ltr') }}">
```

---

## Route

No `Route::resource`. Explicit verbs, grouped by prefix and name.

```php
Route::prefix('cart')->name('cart.')->group(function () {
    Route::get('/', [CartController::class, 'index'])->name('index');
    Route::post('/', [CartController::class, 'store'])->name('store');
    Route::put('/{cartItem}', [CartController::class, 'update'])->name('update');
    Route::delete('/{cartItem}', [CartController::class, 'destroy'])->name('destroy');
});
```

Rules:

- All app routes live in `routes/tenant.php`.
- Customer routes split into `guest`, `auth`, and `['auth', 'verified']` groups.
- One `Route::prefix('admin')->name('admin.')` block holds `guest:admins`, `auth:admins`, then one `Route::middleware('permission:manage_x,admins')` group per resource.
- Two controllers with the same name are aliased on import: `use App\Http\Controllers\Admin\OrderController as AdminOrderController;`.
- Middleware aliases and `redirectGuestsTo` live in `bootstrap/app.php`.

---

## Naming

| Thing | Convention | Example |
| --- | --- | --- |
| Model | singular PascalCase | `Item`, `ItemVariant`, `OrderStatusHistory` |
| Table | snake_case plural | `items`, `order_status_histories` |
| Pivot | singular_singular | `flash_sale_items`, `item_variant_values` |
| Service | `<Domain>Service` | `CartService`, `ItemService` |
| Form request | `<Domain>Request` | `ItemRequest`, `ProfileRequest` |
| Policy | `<Model>Policy` | `OrderPolicy` |
| Event | `<Subject><PastTense>` | `OrderStatusChanged` |
| Listener | `<Verb><Object>` | `NotifyCustomerOfStatusChange` |
| Relations trait | `<Model>Relations` | `ItemRelations` |
| Behaviour trait | capability | `HasMedia`, `ItemPricing`, `CategoryTree` |
| Enum case | PascalCase, snake or kebab value | `PermissionEnum::ManageItems`, `RoleEnum::SuperAdmin` |
| Controller action | seven standard, else a verb | `updateStatus`, `toggle`, `cancel` |
| Test method | `test_` + snake_case sentence | `test_checkout_decrements_stock` |
| Lang key | snake_case, grouped per feature | `admin.item_created` |
| View folder | lowercase domain, `admin/<resource>` | `admin/items/create.blade.php` |
| Route name | `<area>.<resource>.<action>` | `admin.items.index`, `cart.store` |

---

## Small habits

**`casts()` method, never the property.** Enums by class, money as `decimal:2`.

**`DB::transaction` on every method with more than one write.** Return the model from inside the closure.

```php
return DB::transaction(function () use ($data) {
    $item = Item::create($this->itemFields($data));

    $this->saveRelations($item, $data);

    return $item;
});
```

**`lockForUpdate()` on money and stock.** Any path that reads a quantity or a balance before writing it locks the rows first.

```php
// lock rows so two checkouts can't oversell the same stock
$items = $itemIds->map(fn ($id) => Item::query()->lockForUpdate()->find($id));
```

**Explicit view arrays.** 40 `return view(` calls, zero `compact()`.

```php
return view('admin.items.index', [
    'items' => $this->itemService->paginate(),
]);
```

**Every string through `__()`.** snake_case keys, the same key in `lang/en` and `lang/ar`, grouped per feature with blank lines between groups.

```php
// lang/en/admin.php
'items' => 'Items',
'new_item' => 'New item',
'item_created' => 'Item created.',
```

**PHPUnit, not Pest.** One class per subject, `use RefreshDatabase, WithTenantDatabase;`, snake_case sentence names, factories for arrange, services from the container.

```php
public function test_checkout_creates_an_order_and_decrements_stock(): void
{
    $user = User::factory()->create();
    $item = Item::factory()->create(['price' => 20, 'stock' => 5]);

    $cart = Cart::factory()->create(['user_id' => $user->id]);
    $cart->items()->create(['item_id' => $item->id, 'quantity' => 2]);

    $order = app(OrderService::class)
        ->checkout($cart->fresh('items'), $user->id, '123 Test St');

    $this->assertEquals(40.00, $order->subtotal);
    $this->assertEquals(3, $item->fresh()->stock);
}
```

A failure path asserts the exception, then calls:

```php
$this->expectException(\RuntimeException::class);

$service->update($category, ['parent_id' => $category->child_id]);
```

`tests/Feature` covers HTTP and service level. `tests/Unit` covers pure model logic (`CategoryTreeTest`, `DiscountTest`). Shared helpers go in `tests/Concerns`.

**Comments are English, lowercase, and only where the why is not obvious.**

```php
// lock rows so two checkouts can't oversell the same stock
// don't burn more points than the discount actually needed
// build every possible mix of values, one value from each type
```

No Arabic in PHP code. Arabic lives in `lang/ar`, plus a few view labels. No `@param`/`@return` noise; a docblock earns its place with an array shape or a generic:

```php
/** @return array<int, array{value_ids: int[], labels: string[], existing: ?ItemVariant}> */
```

**Not in this codebase:** `declare(strict_types=1)` in app code, `pint.json`, interfaces, repositories, actions, DTOs, observers, global scopes, `Route::resource`.

---

## Where this codebase drifts

These are real inconsistencies in the repo. Do not copy them into new code.

1. **Inline `$request->validate` in customer controllers.** `CartController`, `CheckoutController::store`, `AddressController`, `CommentController`, `ReviewController::store`, both `PasswordResetController`s and the `/locale` route closure validate inline, while every admin CRUD action uses a form request. New code uses a form request everywhere.
2. **Actions without a return type.** `AuthController::showLogin()` and `showRegister()`, and the same two in `Admin\AuthController`. Every action declares `View` or `RedirectResponse`.
3. **`DiscountController` skips its service.** It calls `Discount::create()` and `$discount->update(...$request->validated())` directly. Every other write goes through a service, and this one should too, with whitelisted fields.
4. **Hard-coded English flash messages.** `'Item created.'` in controllers while the views use `__()`. Flash messages get a lang key like everything else.
5. **Relations left inline.** `ItemAttributeType` and `ItemVariant` keep one or two relations on the model instead of a Relations trait. Fine at two, but the split should be consistent.
6. **Formatting.** Mis-indented method bodies and inconsistent blank lines between methods in `ReviewService::create`, `AdminService::delete`, `DatabaseSeeder::run` and `SetLocale`. Match the file around the change and keep one blank line between methods.
