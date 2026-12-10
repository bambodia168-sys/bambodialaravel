{{-- Decorative-only shared preview/public layer. No external resources. --}}
<div class="hb-effects" aria-hidden="true" data-hb-effects-layer>
  <div class="hb-effect hb-effect-ambient">
    <span class="hb-orb hb-orb-left"></span><span class="hb-orb hb-orb-right"></span>
  </div>
  <div class="hb-effect hb-effect-digital">
    <svg class="hb-edge hb-edge-left" viewBox="0 0 240 320" fill="none" focusable="false" aria-hidden="true">
      <g stroke="currentColor" stroke-width="1.2">
        <path d="M-40 62C78 18 108 80 103 158S152 286 244 242M-40 80C64 36 88 92 83 165S133 301 244 262M-40 98C50 54 68 106 63 172S114 316 244 282M-40 116C36 72 48 120 43 179S95 331 244 302"/>
        <path d="M22 25v26m-13-13h26M173 215v20m-10-10h20"/>
        <circle cx="103" cy="158" r="4"/><circle cx="83" cy="165" r="3"/><circle cx="150" cy="254" r="4"/>
      </g>
    </svg>
    <svg class="hb-edge hb-edge-right" viewBox="0 0 240 320" fill="none" focusable="false" aria-hidden="true">
      <g stroke="currentColor" stroke-width="1.2">
        <path d="M-40 62C78 18 108 80 103 158S152 286 244 242M-40 80C64 36 88 92 83 165S133 301 244 262M-40 98C50 54 68 106 63 172S114 316 244 282M-40 116C36 72 48 120 43 179S95 331 244 302"/>
        <circle cx="103" cy="158" r="4"/><circle cx="83" cy="165" r="3"/>
      </g>
    </svg>
  </div>
  <div class="hb-effect hb-effect-heritage">
    @foreach(['left','right'] as $edge)
    <svg class="hb-edge hb-edge-{{ $edge }}" viewBox="0 0 240 320" fill="none" focusable="false" aria-hidden="true">
      <g stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round">
        <path d="M-20 300Q103 236 80 150Q61 82 0 38M-20 282Q81 231 62 156Q42 99 0 72M-20 264Q58 224 44 161Q25 124 0 106"/>
        <path d="M80 150Q95 101 129 82Q129 133 80 150Q126 165 154 143Q143 190 91 180M62 156Q32 106 9 118Q8 157 62 156M91 180Q147 187 169 231Q116 236 91 180"/>
        <path d="M36 228Q65 192 86 204Q72 242 36 228M95 98Q96 58 122 29Q145 69 95 98M124 253Q150 240 177 257Q148 279 124 253"/>
        <path d="M-10 313Q129 288 191 320M0 16Q59 28 80 65"/>
        <circle cx="122" cy="29" r="3"/><circle cx="169" cy="231" r="3"/>
      </g>
    </svg>
    @endforeach
  </div>
</div>
