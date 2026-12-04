@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form class="smm-form" method="post" action="{{ $post ? route('dashboard.social-media.update',$post) : route('dashboard.social-media.store') }}">
 @csrf
 @if($post) @method('PATCH') <input type="hidden" name="version" value="{{ $post->version }}"> @endif
 <label for="smm-body">Post content</label>
 <textarea id="smm-body" name="body" maxlength="3000" required placeholder="Write your post, including any website link…" oninput="document.getElementById('smm-counter').textContent=this.value.length+' / 3000'">{{ old('body',$post?->body ?? '') }}</textarea>
 <small id="smm-counter" class="text-muted">{{ mb_strlen(old('body',$post?->body ?? '')) }} / 3000</small>
 <fieldset class="smm-pages"><legend>Destination Pages</legend>
 @forelse($pages as $page)
 <label><input type="checkbox" name="page_ids[]" value="{{ $page->id }}" @checked(in_array($page->id,(array)old('page_ids',$post?->page_ids ?? []),false))> {{ ucfirst($page->provider) }} · {{ $page->name }}</label>
 @empty <p class="text-muted">Connect a Page before publishing. You can save a draft without a destination.</p>@endforelse
 </fieldset>
 <div class="smm-actions"><button class="btn primary" type="submit">Save draft</button><a class="btn subtle" href="{{ route('dashboard.social-media.pages') }}">Connected Pages</a></div>
 <p class="text-muted">Development preview: save your draft before attaching media and reviewing destinations. Live publishing is disabled.</p>
</form>
