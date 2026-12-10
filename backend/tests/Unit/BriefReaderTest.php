<?php

declare(strict_types=1);

use App\Llm\Fake\BriefReader;
use App\Segment\FieldRegistry;
use App\Segment\SegmentRule;
use App\Segment\SegmentRuleParser;

function briefRegistry(): FieldRegistry
{
    return new FieldRegistry(fn (): array => ['Ankara', 'İstanbul', 'İzmir', 'Muğla']);
}

function condition(string $field, string $operator, mixed $value): array
{
    return ['field' => $field, 'operator' => $operator, 'value' => $value];
}

it('reads the filters a brief states', function (string $brief, array $expected): void {
    $read = (new BriefReader(briefRegistry()))->read($brief);

    expect($read)->toEqualCanonicalizing($expected);

    // Whatever the reader finds must be something the real parser accepts.
    if ($read !== []) {
        expect((new SegmentRuleParser(briefRegistry()))->parse(['version' => 1, 'conditions' => $read]))->toBeInstanceOf(SegmentRule::class);
    }
})->with([
    'the case brief: city, gender, age and a week without orders' => [
        '1 haftadır sipariş vermemiş İstanbul\'daki 25 yaş altı erkekler için kampanya',
        [condition('city', 'eq', 'İstanbul'), condition('gender', 'eq', 'male'), condition('age', 'lt', 25), condition('last_purchase_at', 'not_within_last_days', 7)],
    ],
    'city with a suffix, capital letters' => ['İZMİR\'DEKİ müşterilere duyuru', [condition('city', 'eq', 'İzmir')]],
    'dotless Muğla' => ['Muğla müşterileri', [condition('city', 'eq', 'Muğla')]],
    'two cities' => ['Ankara ve İzmir\'deki müşteriler', [condition('city', 'in', ['Ankara', 'İzmir'])]],
    'woman' => ['kadın müşterilere özel', [condition('gender', 'eq', 'female')]],
    'bayan' => ['bayan müşteriler', [condition('gender', 'eq', 'female')]],
    'age and over, inclusive' => ['40 yaş ve üzeri müşteriler', [condition('age', 'gte', 40)]],
    'age and under, inclusive' => ['30 yaş ve altı', [condition('age', 'lte', 30)]],
    'age above' => ['50 yaş üstü', [condition('age', 'gt', 50)]],
    'age range with a dash' => ['25-35 yaş arası', [condition('age', 'between', [25, 35])]],
    'age range with "ile"' => ['25 ile 35 yaş arasındaki', [condition('age', 'between', [25, 35])]],
    'months become days' => ['2 aydır giriş yapmayan', [condition('last_login_at', 'not_within_last_days', 60)]],
    'a written-out number' => ['iki haftadır sipariş vermeyen', [condition('last_purchase_at', 'not_within_last_days', 14)]],
    'positive action' => ['son 7 günde giriş yapan', [condition('last_login_at', 'within_last_days', 7)]],
    'duration is capped at the parser limit' => ['5 yıl değil 40 aydır alışveriş yapmayan', [condition('last_purchase_at', 'not_within_last_days', 365)]],
    'cart and purchase in one phrase' => [
        'Son 30 gün içinde sepetine ürün ekleyip alışveriş yapmayan müşteriler',
        [condition('last_cart_add_at', 'within_last_days', 30), condition('last_purchase_at', 'not_within_last_days', 30)],
    ],
    'one tier' => ['platinum üyelerimiz', [condition('loyalty_tier', 'eq', 'platinum')]],
    'two tiers, Turkish names' => ['altın ve gümüş seviye üyeler', [condition('loyalty_tier', 'in', ['silver', 'gold'])]],
    'category and a synonym' => ['teknoloji ve moda sevenler', [condition('favorite_category', 'in', ['elektronik', 'moda'])]],
    'platform' => ['android kullanıcıları', [condition('platform', 'eq', 'android')]],
    'language after "dili"' => ['dili İngilizce olan müşteriler', [condition('language', 'eq', 'en')]],
    'language before "konuşan"' => ['Türkçe konuşan müşterilere duyuru', [condition('language', 'eq', 'tr')]],
    'platform and language together' => [
        'Android kullanan ve dili İngilizce olan müşteriler',
        [condition('platform', 'eq', 'android'), condition('language', 'eq', 'en')],
    ],
]);

it('leaves a filter out when the phrase is not clear', function (string $brief): void {
    expect((new BriefReader(briefRegistry()))->read($brief))->toBe([]);
})->with([
    '"ev" inside another word is not a category' => ['evde vakit geçirenlere indirim'],
    'both genders mean everyone' => ['erkek ve kadın müşterilere duyuru'],
    'an age without a number' => ['genç yaş grubuna kampanya'],
    '"yaş altı" read as a tier word' => ['yaş altındaki çocuklar için'],
    'a duration without an action' => ['30 gün boyunca geçerli indirim'],
    'a month-like word is not a unit' => ['3 ayakkabı çifti alana hediye'],
    'an impossible age' => ['300 yaş üstü'],
    'iPhone is not a platform filter' => ['iPhone kullananlar'],
    'a language name that only describes the message' => ['İngilizce mesaj göndermek istiyorum'],
    'both languages mean everyone' => ['Türkçe ve İngilizce konuşan müşteriler'],
    'a city that is not in the list' => ['Trabzon\'daki müşteriler'],
    'empty' => [''],
]);

it('reads the facts a message should repeat', function (string $brief, ?int $discount, ?string $city, array $categories): void {
    expect((new BriefReader(briefRegistry()))->facts($brief))->toBe(['discount' => $discount, 'city' => $city, 'categories' => $categories]);
})->with([
    'percent sign first' => ['İstanbul için %20 indirim', 20, 'İstanbul', []],
    'percent sign last' => ['20% indirimli kampanya', 20, null, []],
    'yüzde with digits' => ['yüzde 15 indirim', 15, null, []],
    'yüzde written out' => ['yüzde yirmi indirim', 20, null, []],
    'no discount' => ['elektronik kategorisi için duyuru', null, null, ['elektronik']],
    'two cities name no single city' => ['Ankara ve İzmir müşterileri', null, null, []],
    '"yüzde" with no number' => ['yüzde yüz memnuniyet', null, null, []],
    'a discount over 99' => ['%150 indirim', null, null, []],
]);

it('names the criteria the customer data cannot filter by', function (string $brief, array $expected): void {
    expect((new BriefReader(briefRegistry()))->unsupported($brief))->toBe($expected);
})->with([
    'a device brand' => ['iPhone kullananlar', ['iPhone kullananlar']],
    'pregnancy' => ['hamile olanlara indirim', ['Hamile olanlar']],
    'a birthday, with a suffix' => ['doğum günü olan müşteriler', ['Doğum günü olanlar']],
    'two at once' => ['iPhone kullanan hamile müşteriler', ['iPhone kullananlar', 'Hamile olanlar']],
    'nothing of the kind' => ['kadın müşterilere özel kampanya', []],
]);

it('takes the city and categories from the audience conditions when they are given', function (): void {
    $reader = new BriefReader(briefRegistry());
    $edited = [condition('city', 'eq', 'Ankara'), condition('favorite_category', 'in', ['moda', 'spor'])];

    expect($reader->facts('İstanbul için elektronik %20 indirim', $edited))
        ->toBe(['discount' => 20, 'city' => 'Ankara', 'categories' => ['moda', 'spor']])
        ->and($reader->facts('İstanbul için %20 indirim', [condition('gender', 'eq', 'male')]))
        ->toBe(['discount' => 20, 'city' => null, 'categories' => []]);
});

it('describes stored values by their Turkish names', function (): void {
    expect((new BriefReader(briefRegistry()))->describe([condition('gender', 'eq', 'female'), condition('loyalty_tier', 'in', ['gold', 'platinum'])]))
        ->toBe('Briefte belirtilen koşullara göre müşteriler seçildi: Cinsiyet: Kadın; Sadakat seviyesi: Altın, Platin.');
});

it('describes the conditions in the chips\' wording', function (): void {
    $reader = new BriefReader(briefRegistry());

    expect($reader->describe([condition('city', 'eq', 'İstanbul'), condition('age', 'between', [25, 35]), condition('last_purchase_at', 'not_within_last_days', 7)]))
        ->toBe('Briefte belirtilen koşullara göre müşteriler seçildi: Şehir: İstanbul; Yaş: 25–35; Son alışveriş tarihi: son 7 gündür yok.');
});
