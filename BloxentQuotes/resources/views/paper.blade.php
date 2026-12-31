@php
    use Paymenter\Extensions\Others\BloxentQuotes\Offers;
    [$start, $end] = $rtl ? ['right', 'left'] : ['left', 'right']; $cells = fn (array $all) => implode('', $rtl ? array_reverse($all) : $all); $money = fn ($sum) => Offers::money((float) $sum, $quote);
    $who = array_filter([$quote->company, $quote->user?->name ?? $quote->name, $quote->user?->email ?? $quote->email]);
@endphp
<!doctype html><html><head><meta charset="utf-8"><style>
@page { margin: 46px 54px 70px; } * { font-family: 'DejaVu Sans'; } body { font-size: 10.5px; line-height: 1.5; color: #16181d; text-align: {{ $start }}; } p { margin: 0; }
table { width: 100%; border-collapse: collapse; } td, th { vertical-align: top; padding: 0; text-align: {{ $start }}; font-weight: normal; } .end { text-align: {{ $end }}; } .quiet { color: #555b66; } .strong { font-weight: bold; }
.title { font-size: 24px; font-weight: bold; line-height: 1.2; color: {{ $colour }}; } .items { margin-top: 24px; } .items th { color: #555b66; padding-bottom: 7px; border-bottom: 1px solid #16181d; } .items td { padding: 10px 0; border-bottom: 1px solid #dfe2e7; } .items .gap { padding-{{ $end }}: 14px; }
.sums { margin-top: 12px; } .sums td { padding: 3px 0; } .total td { font-size: 14px; font-weight: bold; padding-top: 6px; } .words { margin-top: 20px; } .foot { position: fixed; bottom: -48px; left: 0; right: 0; color: #555b66; font-size: 8px; }
</style></head><body>
<div class="foot">{!! $t(Offers::$set['foot'], 125) !!}</div>
<table><tr>{!! $cells(['<td>'.($logo ? '<img src="'.$logo.'" style="max-height: 40px; max-width: 200px" alt="">' : '<p class="strong" style="font-size: 15px">'.$t(config('app.name'), 30).'</p>').'</td>', '<td class="end"><p class="title">'.$t(__('bxquotes::t.quote'), 30).'</p><p>'.$t($quote->number).'</p></td>']) !!}</tr></table>
<div style="height: 26px"></div>
<table><tr>{!! $cells(['<td style="width: 55%"><p class="quiet">'.$t(__('bxquotes::t.for')).'</p>'.implode('', array_map(fn ($one) => '<p>'.$t($one, 45).'</p>', $who)).'</td>', '<td class="end"><p>'.$t($quote->sent_at?->isoFormat('LL')).'</p><p class="quiet">'.$t(__('bxquotes::t.good_until', ['day' => $quote->until?->isoFormat('LL')]), 45).'</p></td>']) !!}</tr></table>
@if ($quote->title) <p class="strong words" style="font-size: 14px">{!! $t($quote->title, 65) !!}</p> @endif
@if ($quote->text) <div style="margin-top: 8px">{!! $t($quote->text) !!}</div> @endif
<table class="items"><thead><tr>{!! $cells(['<th class="gap">'.$t(__('bxquotes::t.what')).'</th>', '<th class="end gap" style="width: 9%">'.$t(__('bxquotes::t.many')).'</th>', '<th class="end gap" style="width: 24%">'.$t(__('bxquotes::t.price')).'</th>', '<th class="end" style="width: 17%">'.$t(__('bxquotes::t.once_head')).'</th>']) !!}</tr></thead><tbody>
@foreach ($quote->lines as $line)
    @php
        $price = Offers::price($line, $quote, $quote->user); $has = collect($line->options)->filter(fn ($one) => filled($one['value'] ?? null) && ($one['value_name'] ?? 'No') !== 'No')->map(fn ($one) => $one['option_name'].($one['value_name'] === 'Yes' ? '' : ': '.$one['value_name']))->join(', ');
        $first = '<td class="gap"><p class="strong">'.$t($line->name, 42).'</p>'.($line->text ? '<p>'.$t($line->text, 48).'</p>' : '').($has ? '<p class="quiet">'.$t($has, 48).'</p>' : '').($line->optional ? '<p class="quiet">'.$t(__($line->taken ? 'bxquotes::t.optional' : 'bxquotes::t.not_taken')).'</p>' : '').'</td>';
    @endphp
    <tr>{!! $cells([$first, '<td class="end gap">'.$line->quantity.'</td>', '<td class="end gap">'.($line->repeats() ? '<p>'.$t($money($price->price * $line->quantity)).'</p><p class="quiet">'.$t(Offers::every($line->plan), 30).'</p>' : '').'</td>', '<td class="end">'.(($once = ($line->repeats() ? 0 : $price->price) + $price->setup_fee) > 0 ? $t($money($once * $line->quantity)) : '').'</td>']) !!}</tr>
@endforeach
</tbody></table>
<table class="sums">
    <tr class="total">{!! $cells(['<td>'.$t(__('bxquotes::t.first_bill')).'</td>', '<td class="end">'.$t($money($sums['now'])).'</td>']) !!}</tr>
    @if ($sums['tax'] > 0) <tr>{!! $cells(['<td class="quiet">'.$t(__('bxquotes::t.tax_in')).'</td>', '<td class="end quiet">'.$t($money($sums['tax'])).'</td>']) !!}</tr> @endif
    @foreach ($sums['later'] as $every => $sum) <tr>{!! $cells(['<td>'.$t(__('bxquotes::t.later')).'</td>', '<td class="end">'.$t($money($sum)).' '.$t($every).'</td>']) !!}</tr> @endforeach
</table>
@foreach ($terms->unique('id') as $rule) <div class="words"><p class="strong">{!! $t(__('bxquotes::t.contract')) !!}</p>@foreach ($rule->said(false) as $one) <p>{!! $t($one) !!}</p> @endforeach @if ($rule->text) <p class="quiet">{!! $t($rule->text) !!}</p> @endif</div> @endforeach
@if ($quote->foot) <div class="words">{!! $t($quote->foot) !!}</div> @endif
@if ($quote->state === 'accepted') <p class="words strong">{!! $t(__('bxquotes::t.accepted_by', ['name' => $quote->signed['name'] ?? '', 'day' => $quote->decided_at?->isoFormat('LL')])) !!}</p> @endif
</body></html>
