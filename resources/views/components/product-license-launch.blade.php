<section class="panel launch-panel" id="license-launch" aria-labelledby="license-launch-title">
  <div class="panel-head">
    <div>
      <h2 id="license-launch-title">Product license readiness</h2>
      <p>{{ $administration ? 'Marketplace launch queue' : 'Your product launch queue' }} · Draft, pending, in review and rejected products. This checks recorded definitions, not legal approval of a product.</p>
    </div>
  </div>
  @php
    $regular = $launchSummary['regular'];
    $extended = $launchSummary['extended'];
    $definitions = $launchSummary['definitions'];
    $labels = ['typed' => 'Active typed terms', 'unclassified' => 'Unclassified — review', 'missing' => 'Not selected', 'invalid' => 'Inactive or mismatched', 'not_offered' => 'Not offered'];
  @endphp
  <div class="launch-metrics">
    <div class="launch-metric"><span>Products in preparation</span><strong>{{ $regular['total'] }}</strong></div>
    <div class="launch-metric"><span>Typed Regular assigned</span><strong>{{ $regular['typed'] }}/{{ $regular['total'] }}</strong></div>
    <div class="launch-metric"><span>Regular missing</span><strong>{{ $regular['missing'] }}</strong></div>
    <div class="launch-metric"><span>Regular needs review</span><strong>{{ $regular['unclassified'] + $regular['invalid'] }}</strong></div>
    <div class="launch-metric"><span>Typed Extended offers</span><strong>{{ $extended['typed'] }}/{{ $extended['total'] }}</strong></div>
  </div>
  <div class="launch-plan">
    <div>
      <h3>Available definitions</h3>
      <ul class="launch-checks">
        <li><span>{{ $definitions['regular'] }}</span> Active Regular definitions</li>
        <li><span>{{ $definitions['extended'] }}</span> Active Extended definitions</li>
        <li><span>{{ $definitions['unclassified'] }}</span> Active unclassified definitions</li>
      </ul>
      <p class="hint">Legacy references retain their existing terms. Do not infer a new commercial right from a legacy label.</p>
      @if($administration)
        <a class="btn subtle compact" href="{{ route('dashboard.licenses.index', ['definition_tier'=>'unclassified']) }}#license-definitions">Review unclassified definitions</a>
      @endif
    </div>
    <div>
      <h3>Prepare licensing before launch</h3>
      <ol>
        <li>Read the active license terms and confirm they match your distribution rights.</li>
        <li>Choose the reviewed Regular definition in Builder. Configure Extended only if offered.</li>
        <li>Save the draft, upload the original release and submit for independent review.</li>
      </ol>
      @if($administration)
        <a class="btn subtle compact" href="{{ route('dashboard.products.index', ['tab'=>'readiness']) }}">Open product launch readiness</a>
      @endif
    </div>
  </div>
  <div class="table-scroll">
    <table class="data-table launch-checklist">
      <thead><tr><th>Product</th><th>Stage</th><th>Regular definition</th><th>Extended definition</th><th>Next action</th></tr></thead>
      <tbody>
      @forelse($launchQueue as $launchProduct)
        @php
          $regularState = \App\Support\ProductLicensingReadiness::state($launchProduct, 'regular');
          $extendedState = \App\Support\ProductLicensingReadiness::state($launchProduct, 'extended');
        @endphp
        <tr>
          <td><strong>{{ $launchProduct->title }}</strong><div class="text-muted mono">{{ $launchProduct->public_id }}</div></td>
          <td>{{ ucfirst(str_replace('_', ' ', $launchProduct->status)) }}</td>
          @foreach([[$regularState,$launchProduct->licenseDefinition],[$extendedState,$launchProduct->extendedLicenseDefinition]] as [$state,$definition])
            <td>
              <span class="launch-status {{ $state === 'typed' ? 'launch-pass' : ($state === 'not_offered' ? '' : 'launch-attention') }}">{{ $labels[$state] }}</span>
              @if($definition && $state !== 'not_offered')
                <div>{{ $definition->name }} · v{{ $definition->version }}</div>
                @if($definition->status === 'active')
                  <a href="{{ $definition->publicUrl() }}" target="_blank" rel="noopener noreferrer">Read published terms</a>
                @endif
              @endif
            </td>
          @endforeach
          <td>
            @if($administration)
              <a class="btn subtle compact" href="{{ route('dashboard.products.index', ['tab'=>'readiness','q'=>$launchProduct->public_id]) }}">Review product</a>
            @else
              <a class="btn subtle compact" href="{{ $launchProduct->builderUrl() }}">Open Builder</a>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="5" class="empty-cell">No products in preparation.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  <x-pagination :paginator="$launchQueue"/>
  <p class="launch-note hint">No automatic assignments, new rights, prices, releases or customer keys are created by this report.</p>
</section>
