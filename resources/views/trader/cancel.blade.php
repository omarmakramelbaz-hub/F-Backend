@if($row->voided_at)<br><small>اتلغت {{ $when($row->voided_at) }}</small>
@elseif(!$viewer)<form method="POST" action="{{ route('trader.cancel', $row->id) }}" data-confirm="نلغي العملية دي؟ هتفضل ظاهرة ومشطوبة، والأرصدة هتتحسب من غيرها.">@csrf<button class="link">إلغاء العملية</button></form>@endif
