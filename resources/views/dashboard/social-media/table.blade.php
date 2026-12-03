<div class="table-scroll"><table class="data-table"><thead><tr><th>Post</th><th>Status</th><th>Destinations</th><th>Updated (Cambodia)</th><th>Action</th></tr></thead><tbody>
@forelse($posts as $post)
<tr><td>{{ \Illuminate\Support\Str::limit($post->body,100) }}</td><td><span class="role-pill">{{ \App\Models\SocialMediaPost::STATUSES[$post->status] ?? $post->status }}</span></td><td>{{ count($post->page_ids ?? []) }}</td><td>{{ $post->updated_at?->timezone('Asia/Phnom_Penh')->format('d M Y H:i') }}</td><td><a href="{{ route('dashboard.social-media.show',$post) }}" class="btn subtle">View</a></td></tr>
@empty<tr><td colspan="5" class="empty-cell">No posts yet. Create a draft to get started.</td></tr>@endforelse
</tbody></table></div>
