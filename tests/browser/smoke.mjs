import {chromium} from 'playwright';
import fs from 'node:fs/promises';

const origin = process.env.BASE_URL || 'http://127.0.0.1:8094';
const out = process.env.BROWSER_ARTIFACT_DIR || 'browser-artifacts';
await fs.mkdir(out,{recursive:true});

const devices = [
  {name:'desktop',viewport:{width:1440,height:900},mobile:false},
  {name:'tablet',viewport:{width:820,height:1180},mobile:true},
  {name:'iphone-emulation',viewport:{width:390,height:844},mobile:true},
  {name:'android-emulation',viewport:{width:412,height:915},mobile:true},
];
const paths = ['/', '/search', '/jobs', '/creators', '/login', '/register', '/forgot-password'];
const creatorColumns=width=>width>=1240?4:width>=992?3:width>=640?2:1;
const browser = await chromium.launch({headless:true});
let checks=0;
try {
  for(const device of devices){
    const context=await browser.newContext({
      viewport:device.viewport,deviceScaleFactor:device.mobile?2:1,
      isMobile:device.mobile,hasTouch:device.mobile,
    });
    const page=await context.newPage();
    for(const path of paths){
      const response=await page.goto(origin+path,{waitUntil:'networkidle',timeout:30000});
      if(!response || response.status()!==200)
        throw new Error(device.name+' '+path+' returned '+response?.status());
      if(!(await page.locator('main, .site-body, .auth-body').count()))
        throw new Error(device.name+' '+path+' has no renderable page root');
      const measured=await page.evaluate(()=>({
        documentWidth:document.documentElement.scrollWidth,
        viewport:window.innerWidth,
        pageHeight:document.documentElement.scrollHeight,
      }));
      if(measured.documentWidth>measured.viewport+5)
        throw new Error(device.name+' '+path+' horizontal overflow '+JSON.stringify(measured));
      const typeSize=await page.evaluate(()=>parseFloat(getComputedStyle(document.body).fontSize));
      if(typeSize!==14)
        throw new Error(device.name+' '+path+' body font must use 14px platform token, saw '+typeSize);
      checks++;
      // Page backgrounds must be static, theme-aware and scoped to page content.
      const isAuth=['/login','/register','/forgot-password'].includes(path);
      const backdrop=page.locator(isAuth?'body.auth-body':'main.site-main');
      if(await backdrop.getAttribute('data-page-background')!==(isAuth?'ambient':'standard'))
        throw new Error(device.name+' '+path+' incorrect background mode');
      const backgrounds=[];
      for(const theme of ['light','dark']){
        const snapshot=await backdrop.evaluate((el,theme)=>{
          document.documentElement.dataset.theme=theme;
          const style=getComputedStyle(el);
          return {image:style.backgroundImage,color:style.backgroundColor,animation:style.animationName};
        },theme);
        if(snapshot.animation!=='none' || (isAuth ? !snapshot.image.includes('radial-gradient') : snapshot.image!=='none'))
          throw new Error(device.name+' '+path+' '+theme+' background mode regression '+JSON.stringify(snapshot));
        backgrounds.push(snapshot);
      }
      if(backgrounds[0].color===backgrounds[1].color)
        throw new Error(device.name+' '+path+' background must respond to theme');
      await page.evaluate(()=>{document.documentElement.dataset.theme=localStorage.getItem('bambodia-theme')||'light';});
      checks+=3;
      if(path==='/'){
        // The static Aurora hero preserves the original content geometry,
        // responds to both themes, and does not introduce animation or controls.
        const hero=page.locator('.marketplace-hero-scene');
        if(await hero.count()!==1 ||
           await hero.locator('.marketplace-home-hero').count()!==1 ||
           await hero.locator('h1').count()!==1 ||
           await hero.locator('.hero-search').count()!==1 ||
           await hero.locator('.hero-links a').count()!==4 ||
           await hero.locator('.hero-quick-actions a').count()<2)
          throw new Error(device.name+' homepage hero structure changed');
        const heroResults=[];
        for(const theme of ['light','dark']){
          const result=await hero.evaluate((element,theme)=>{
            document.documentElement.dataset.theme=theme;
            const rect=element.getBoundingClientRect();
            const inner=element.querySelector('.marketplace-home-hero').getBoundingClientRect();
            const backdrop=getComputedStyle(element);
            const effect=getComputedStyle(element,'::before');
            const grid=getComputedStyle(element,'::after');
            return {
              theme,
              base:backdrop.backgroundColor,
              image:effect.backgroundImage,
              animation:effect.animationName,
              grid:grid.backgroundImage,
              left:rect.left,right:rect.right,
              innerLeft:inner.left,innerRight:inner.right,
              rootWidth:document.documentElement.clientWidth,
              scrollWidth:document.documentElement.scrollWidth,
            };
          },theme);
          if((result.image.match(/radial-gradient/g)||[]).length!==3 ||
             !result.grid.includes('linear-gradient') ||
             result.animation!=='none' ||
             Math.abs(result.left)>1 ||
             Math.abs(result.right-result.rootWidth)>4 ||
             result.scrollWidth>result.rootWidth+5 ||
             result.innerLeft<0 || result.innerRight>result.rootWidth+4)
            throw new Error(device.name+' '+theme+' ambient hero regression '+JSON.stringify(result));
          heroResults.push(result);
        }
        if(heroResults[0].base!=='rgb(246, 248, 252)' ||
           heroResults[1].base!=='rgb(7, 22, 43)')
          throw new Error(device.name+' static Aurora theme palette regression '+JSON.stringify(heroResults));
        await page.emulateMedia({reducedMotion:'reduce'});
        const still=await hero.evaluate(element=>getComputedStyle(element,'::before').animationName);
        if(still!=='none')throw new Error(device.name+' hero animation ignores reduced motion');
        await page.emulateMedia({reducedMotion:'no-preference'});
        await page.evaluate(()=>{document.documentElement.dataset.theme=localStorage.getItem('bambodia-theme')||'light';});
        checks+=5;
        // Validate readable type sizing and WCAG AA color tokens on both theme palettes.
        const textMetrics=await page.evaluate(()=>{
          const heading=document.querySelector('.hero h1');
          const style=getComputedStyle(heading);
          const heroButton=document.querySelector('.hero-search .btn');
          const placeholder=document.querySelector('.hero-search input');
          return {
            fontSize:parseFloat(style.fontSize),
            lineHeight:parseFloat(style.lineHeight),
            letterSpacing:style.letterSpacing,
            headingWidth:heading.scrollWidth,
            availableWidth:heading.clientWidth,
            buttonSize:heroButton?parseFloat(getComputedStyle(heroButton).fontSize):14,
            placeholderSize:placeholder?parseFloat(getComputedStyle(placeholder,'::placeholder').fontSize):12,
          };
        });
        if(textMetrics.fontSize>56 || textMetrics.lineHeight<textMetrics.fontSize*1.17
            || (textMetrics.letterSpacing!=='normal' && parseFloat(textMetrics.letterSpacing)<-.25)
            || textMetrics.headingWidth>textMetrics.availableWidth+3
            || textMetrics.buttonSize!==14 || textMetrics.placeholderSize>12)
          throw new Error(device.name+' inconsistent or overlapping hero typography: '+JSON.stringify(textMetrics));
        for(const theme of ['light','dark']){
          const ratios=await page.evaluate(theme=>{
            const root=document.documentElement;
            const originalTheme=root.dataset.theme;
            root.dataset.theme=theme;
            const style=getComputedStyle(root);
            const color=key=>style.getPropertyValue(key).trim();
            const lum=hex=>{
              const channels=[1,3,5].map(i=>{
                const c=parseInt(hex.slice(i,i+2),16)/255;
                return c<=.04045?c/12.92:((c+.055)/1.055)**2.4;
              });
              return .2126*channels[0]+.7152*channels[1]+.0722*channels[2];
            };
            const ratio=(a,b)=>{
              const x=lum(color(a)),y=lum(color(b));
              return (Math.max(x,y)+.05)/(Math.min(x,y)+.05);
            };
            const result={
              bodyOnSurface:ratio('--text','--surface'),
              bodyOnBackground:ratio('--text','--bg'),
              helperOnSurface:ratio('--muted','--surface'),
              helperOnBackground:ratio('--muted','--bg'),
              accentOnSurface:ratio('--accent','--surface'),
              primaryButton:ratio('--accent-contrast','--accent'),
              secondaryButton:ratio('--secondary-contrast','--secondary'),
            };
            root.dataset.theme=originalTheme;
            return result;
          },theme);
          for(const [name,value] of Object.entries(ratios)){
            if(value<4.5)
              throw new Error(device.name+' '+theme+' '+name+' insufficient contrast ratio '+value.toFixed(2));
          }
        }
        // UI action convention: never add decorative arrows after button labels.
        const decoratedActions=[
          '.marketplace-freelancer-section .marketplace-section-heading .btn svg',
          '#bambodia-jobs .marketplace-section-heading .btn svg',
          '.home-blog-heading-actions > .btn svg',
          '.blog-card-read svg',
          '.bambodia-job-button svg',
          '.marketplace-home-feed .marketplace-card-live-preview svg',
          '.nav-category-explore svg',
        ];
        for(const selector of decoratedActions){
          if(await page.locator(selector).count())
            throw new Error(device.name+' has trailing action arrow '+selector);
        }
        // The arrow-only slider controls must remain functional.
        if(!(await page.locator('[data-home-blog-next] svg').count()))
          throw new Error(device.name+' blog navigation control lost its arrow');
        // All selected homepage previews remain visible at every viewport.
        // Small-screen discovery uses two columns without hiding item types.
        const service=page.getByText('Browser QA Published Service').first();
        if(!(await service.count()) || !(await service.isVisible()))
          throw new Error(device.name+' homepage missing approved listing');
        // Shared listing cards: clickable artwork/title, two-line text and
        // four / three / two responsive columns without clipped or hidden links.
        const cards=await page.locator('.marketplace-home-feed .marketplace-card').count();
        if(cards<1 || cards>12)
          throw new Error(device.name+' homepage must show at most twelve cards; saw '+cards);
        const cardMetrics=await page.evaluate(()=>{
          const grid=document.querySelector('.marketplace-home-feed');
          const card=grid?.querySelector('.marketplace-card');
          const art=card?.querySelector('.marketplace-card-art');
          const title=card?.querySelector('h3 a');
          const creator=card?.querySelector('.marketplace-card-creator');
          const badge=card?.querySelector('.marketplace-card-type');
          const price=card?.querySelector('.marketplace-card-price');
          if(!grid || !card || !art || !title || !creator || !price || !badge)
            return {missing:true};
          const titleStyle=getComputedStyle(title);
          const badgeStyle=getComputedStyle(badge);
          return {
            columns:getComputedStyle(grid).gridTemplateColumns.split(' ').length,
            visibleCards:[...grid.querySelectorAll('.marketplace-card')]
              .filter(item=>getComputedStyle(item).display!=='none').length,
            cardRight:card.getBoundingClientRect().right,
            titleClamp:titleStyle.webkitLineClamp,
            fullTitleWidth:Math.abs(title.getBoundingClientRect().width
              - card.querySelector('h3').getBoundingClientRect().width)<2,
            sameDestination:art.href===title.href,
            hasSummary:!!card.querySelector('.marketplace-card-summary'),
            hasCreator:!!creator.querySelector('a[href*="/creators/"]'),
            hasCategory:!!card.querySelector('.marketplace-card-category a[href*="/search?type="]'),
            typeBadge:badgeStyle.textShadow==='none' && badgeStyle.boxShadow==='none'
              && badgeStyle.backgroundColor==='rgba(0, 0, 0, 0)' && parseFloat(badgeStyle.borderRadius)>0,
            priceSymbol:price.textContent.trim().startsWith('$'),
            hasUnsupportedRatings:!!card.querySelector('.marketplace-card-rating'),
            guestSave:!!card.querySelector('.marketplace-card-save, .save-star, .marketplace-card-actions'),
          };
        });
        const expectedColumns=device.viewport.width>=1200?4:device.viewport.width>700?3:2;
        if(cardMetrics.missing || cardMetrics.columns!==expectedColumns
          || cardMetrics.visibleCards!==cards || cardMetrics.cardRight>device.viewport.width+3
          || cardMetrics.titleClamp!=='2' || !cardMetrics.fullTitleWidth
          || !cardMetrics.sameDestination || cardMetrics.hasSummary || !cardMetrics.hasCreator
          || !cardMetrics.priceSymbol || cardMetrics.hasUnsupportedRatings || cardMetrics.guestSave
          || !cardMetrics.hasCategory || !cardMetrics.typeBadge)
          throw new Error(device.name+' compact listing card regression '+JSON.stringify(cardMetrics));
        const featuredProduct=page.locator('.marketplace-home-feed .marketplace-card')
          .filter({hasText:'Browser QA Published Product'});
        if(!(await featuredProduct.locator('.marketplace-card-featured').isVisible()) ||
           !(await featuredProduct.locator('.marketplace-card-live-preview').isVisible()))
          throw new Error(device.name+' published product Featured/Live Preview missing');
        const previewHref=await featuredProduct.locator('.marketplace-card-live-preview').getAttribute('href');
        if(previewHref!=='https://example.com/original-browser-product-preview')
          throw new Error(device.name+' product demo link must be creator-provided, not invented');
        // Public discovery cards keep portfolio links intact with circular avatars.
        const freelancerCards=page.locator('.public-creator-grid .public-creator-card');
        if(await freelancerCards.count()!==8)
          throw new Error(device.name+' expected 8 public freelancer preview cards');
        if(!(await page.getByRole('heading',{name:'Freelancers',exact:true}).isVisible()))
          throw new Error(device.name+' freelancer heading missing');
        const creatorDirectory=page.locator('.marketplace-freelancer-section a[href*="/creators"]')
          .filter({hasText:'Browse creator profiles'}).first();
        if(!(await creatorDirectory.isVisible()))
          throw new Error(device.name+' freelancer showcase directory label or target mismatch');
        // Marketplace footer is concise, accessible and destination-safe.
        // Changing copy must never retarget listing filters or jobs.
        const marketplaceFooterLinks=await page.locator('.footer-columns > div:nth-child(2) a')
          .evaluateAll(anchors=>anchors.map(anchor=>({
            label:anchor.textContent.trim(),
            href:anchor.getAttribute('href')||''
          })));
        const expectedMarketplaceFooter=[
          ['Projects','type=project'],
          ['Products','type=product'],
          ['Freelance','type=freelance'],
          ['Services','type=service'],
          ['Jobs','/jobs']
        ];
        if(marketplaceFooterLinks.length!==expectedMarketplaceFooter.length ||
           marketplaceFooterLinks.some((link,i)=>
             link.label!==expectedMarketplaceFooter[i][0] ||
             !link.href.includes(expectedMarketplaceFooter[i][1])))
          throw new Error(device.name+' marketplace footer category links mismatch '+
            JSON.stringify(marketplaceFooterLinks));
        if(await page.locator('#marketplace-category-track').count())
          throw new Error(device.name+' retired category slider is still rendered');
        if(await page.getByText('Browser QA Private Freelancer').count())
          throw new Error(device.name+' private profile leaked');
        const freelancerGeometry=await page.locator('.public-creator-grid').evaluate(grid=>({
          columns:getComputedStyle(grid).gridTemplateColumns.split(' ').length,
          items:[...grid.children].filter(card=>card.getClientRects().length).map(card=>({
            href:card.querySelector('h3 a')?.getAttribute('href'),
            avatarHref:card.querySelector('a.public-creator-avatar')?.getAttribute('href'),
            avatarTag:card.querySelector('.public-creator-avatar')?.tagName,
            countLink:card.querySelector('.public-creator-listings')?.getAttribute('href'),
            avatarHeight:card.querySelector('.public-creator-avatar')?.getBoundingClientRect().height,
            publicProfileLabel:card.textContent.includes('Public profile'),
            right:card.getBoundingClientRect().right,
            avatarWidth:card.querySelector('.public-creator-avatar')?.getBoundingClientRect().width,
            avatarOffset:(()=>{
              const avatar=card.querySelector('.public-creator-avatar')?.getBoundingClientRect();
              const title=card.querySelector('.public-creator-details')?.getBoundingClientRect();
              return avatar&&title?title.left-avatar.right:-1;
            })(),
          })),
        }));
        const expectedCreatorColumns=creatorColumns(device.viewport.width);
        if(freelancerGeometry.columns!==expectedCreatorColumns ||
           freelancerGeometry.items.length!==2*expectedCreatorColumns ||
           freelancerGeometry.items.some(c=>!/^https?:\/\/[^/]+\/creators\/[0-9]{8}$/.test(c.href??'') ||
             c.href!==c.avatarHref || c.avatarTag!=='A' ||
             c.countLink!==c.href || c.publicProfileLabel ||
             c.right>device.viewport.width+3 ||
             c.avatarWidth<56 || c.avatarWidth>68 ||
             c.avatarWidth!==c.avatarHeight || c.avatarOffset<0))
          throw new Error(device.name+' freelancer grid regression '+JSON.stringify(freelancerGeometry));
        if(device.name==='desktop'){
          await page.setViewportSize({width:1100,height:900});
          const density=await page.locator('.public-creator-grid').evaluate(grid=>({
            columns:getComputedStyle(grid).gridTemplateColumns.split(' ').length,
            cards:[...grid.children].filter(card=>card.getClientRects().length).length,
          }));
          await page.setViewportSize(device.viewport);
          if(density.columns!==3 || density.cards!==6)
            throw new Error('Smaller desktop must show two rows of three freelancers');
        }
        const avatarCard=freelancerCards.filter({hasText:'Browser QA Creator'}).first();
        if(await avatarCard.count()!==1)
          throw new Error(device.name+' missing uploaded-avatar test creator');
        const paletteSets=[];
        for(const theme of ['light','dark']){
          const palettes=await freelancerCards.evaluateAll((cards,theme)=>{
            document.documentElement.dataset.theme=theme;
            return cards.map(card=>getComputedStyle(card).backgroundImage).sort();
          },theme);
          if(new Set(palettes).size!==4)
            throw new Error(device.name+' missing distinct '+theme+' creator card styles');
          paletteSets.push(palettes);
        }
        if(paletteSets[0].some(palette=>paletteSets[1].includes(palette)))
          throw new Error(device.name+' a creator card does not adapt to dark mode');
        await page.evaluate(()=>{document.documentElement.dataset.theme=localStorage.getItem('bambodia-theme')||'light';});
        const badgeRail=avatarCard.locator('.public-creator-badge-rail');
        const badgeTrack=avatarCard.locator('.public-creator-badge-track');
        if(await avatarCard.locator('[data-creator-badge-copy][aria-hidden="true"][inert]').count()!==1 ||
           await freelancerCards.locator('.public-creator-badge-toggle').count() ||
           await badgeTrack.evaluate(el=>getComputedStyle(el).animationName)!=='public-creator-badge-scroll')
          throw new Error(device.name+' long award row should scroll with an inaccessible visual repeat');
        if(!device.mobile){
          await badgeRail.hover();
          if(await badgeTrack.evaluate(el=>getComputedStyle(el).animationPlayState)!=='paused')
            throw new Error(device.name+' hover did not pause the badge row');
          await page.mouse.move(0,0);
          if(await badgeTrack.evaluate(el=>getComputedStyle(el).animationPlayState)!=='running')
            throw new Error(device.name+' the badge row did not resume after hover');
        }
        await badgeRail.locator('.creator-badge-row:not([data-creator-badge-copy]) .creator-badge').first().focus();
        if(await badgeTrack.evaluate(el=>getComputedStyle(el).animationName)!=='none')
          throw new Error(device.name+' the badge row should stay still for keyboard browsing');
        await avatarCard.locator('.public-creator-avatar').focus();
        await page.emulateMedia({reducedMotion:'reduce'});
        if(await badgeTrack.evaluate(el=>getComputedStyle(el).animationName)!=='none' ||
           await avatarCard.locator('.public-creator-avatar').evaluate(el=>getComputedStyle(el,'::before').animationName)!=='none')
          throw new Error(device.name+' public creator effects should respect reduced motion');
        await page.emulateMedia({reducedMotion:'no-preference'});
        const uploadedAvatar=avatarCard.locator('a.public-creator-avatar img');
        if(await uploadedAvatar.count()!==1)
          throw new Error(device.name+' uploaded creator avatar was replaced by an initial');
        const avatarRender=await uploadedAvatar.evaluate(img=>({
          complete:img.complete,
          naturalWidth:img.naturalWidth,
          src:img.getAttribute('src')||'',
          alt:img.getAttribute('alt')||'',
          objectFit:getComputedStyle(img).objectFit,
          objectPosition:getComputedStyle(img).objectPosition,
          paddingTop:parseFloat(getComputedStyle(img).paddingTop),
          paddingBottom:parseFloat(getComputedStyle(img).paddingBottom),
        }));
        if(!avatarRender.complete || avatarRender.naturalWidth<1 ||
           !avatarRender.src.includes('/storage/profile-avatars/browser-qa-creator.webp') ||
           avatarRender.alt!=='Browser QA Creator profile photo' ||
           avatarRender.objectFit!=='cover' ||
           avatarRender.objectPosition!=='50% 15%' ||
           avatarRender.paddingTop!==0 || avatarRender.paddingBottom!==0)
          throw new Error(device.name+' uploaded creator avatar did not load '+JSON.stringify(avatarRender));
        const target=await avatarCard.locator('a.public-creator-avatar').getAttribute('href');
        const profileResponse=await page.request.get(target);
        const profileHtml=await profileResponse.text();
        if(!profileResponse.ok() || !profileHtml.includes('Browser QA Creator') ||
           profileHtml.includes('public-creator-cards.js') || profileHtml.includes('data-card-style='))
          throw new Error(device.name+' uploaded avatar links to an inaccessible creator profile');
        const firstFreelancer=freelancerCards.first();
        if(!(await firstFreelancer.getByRole('link',{name:/approved listings?/}).count()))
          throw new Error(device.name+' approved listing count missing');
        if(await page.locator('.public-creator-card [data-rating],.public-creator-card .rating-stars').count())
          throw new Error(device.name+' unverified rating surfaced');
        checks+=4;
        if(!(await page.getByText('Browser QA Published Freelance Job').first().isVisible()))
          throw new Error(device.name+' homepage missing approved job');
        const jobRows=page.locator('#bambodia-jobs .bambodia-job-row');
        if(await jobRows.count()!==1 || await page.locator('#bambodia-jobs .marketplace-jobs-grid').count())
          throw new Error(device.name+' homepage job list markup regression');
        const homeJob=await jobRows.first().evaluate(row=>({
          title:row.querySelector('h3 a')?.textContent,
          name:row.querySelector('.bambodia-job-meta')?.textContent,
          budget:row.querySelector('.bambodia-job-budget strong')?.textContent,
          action:row.querySelector('.bambodia-job-button')?.getAttribute('href'),
          width:row.getBoundingClientRect().width,
          right:row.getBoundingClientRect().right,
        }));
        if(!homeJob.title.includes('Browser QA Published Freelance Job') ||
           !homeJob.name.includes('Browser QA Client') ||
           !homeJob.budget.includes('$240.00') ||
           !homeJob.action?.includes('/jobs/') ||
           homeJob.right>device.viewport.width+4)
          throw new Error(device.name+' job row incorrect '+JSON.stringify(homeJob));
        checks+=3;
        // Ten newest real posts; a responsive scroll rail exposes five cards
        // per desktop view, with older posts moving right-to-left on Next.
        const blog=page.locator('#bambodia-blog');
        const blogTrack=blog.locator('[data-home-blog-track]');
        const blogCards=blog.locator('.home-blog-card');
        if(await blog.count()!==1 || await blogCards.count()!==10 ||
           !(await blog.getByRole('heading',{name:'Latest from the Blog'}).isVisible()))
          throw new Error(device.name+' homepage blog is not ten published cards');
        if(await blog.getByText('Browser QA Hidden Draft Article').count() ||
           await blog.getByText('Browser QA Blog Article 11').count())
          throw new Error(device.name+' hidden or older blog article leaked');
        if(!(await blogCards.first().getByRole('link',{name:/Browser QA Blog Article 01/}).count()) ||
           !(await blogCards.first().locator('.blog-card-media img').count()))
          throw new Error(device.name+' homepage blog card media missing');
        // Both upload-backed video and external YouTube featured posts must
        // have real media sources/thumbnail layers, not the old text-only tile.
        const uploaded=blogCards.filter({hasText:'Browser QA Blog Article 03'}).first();
        const youtubeCard=blogCards.filter({hasText:'Browser QA Blog Article 04'}).first();
        const nativeVideo=uploaded.locator('video[data-blog-video-poster]');
        const youtubeThumbnail=youtubeCard.locator('img[data-blog-youtube-thumbnail]');
        if(await nativeVideo.count()!==1 ||
           await uploaded.locator('.blog-card-play-overlay').count()!==1 ||
           await youtubeThumbnail.count()!==1 ||
           await youtubeCard.locator('.blog-card-play-overlay').count()!==1)
          throw new Error(device.name+' premium video/YouTube blog media stages missing');
        const uploadedSource=await nativeVideo.locator('source').getAttribute('src');
        const youtubeSource=await youtubeThumbnail.getAttribute('src');
        if(!uploadedSource?.includes('/media/') || !uploadedSource.endsWith('#t=0.1') ||
           youtubeSource!=='https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg' ||
           await blog.locator('.blog-card-media iframe').count()!==0 ||
           await blog.getByText('Video article').count()!==0)
          throw new Error(device.name+' blog media URL, third-party or fallback regression');
        const uploadedFrame=await nativeVideo.evaluate(video=>({
          paused:video.paused,
          fit:getComputedStyle(video).objectFit,
          overlay:!!video.closest('.blog-card-media')?.querySelector('.blog-card-media-backdrop'),
        }));
        if(!uploadedFrame.paused || uploadedFrame.fit!=='cover' || !uploadedFrame.overlay)
          throw new Error(device.name+' video preview must remain paused with premium fallback');
        if(device.viewport.width>=720){
          await nativeVideo.scrollIntoViewIfNeeded();
          await page.waitForFunction(()=>{
            const video=document.querySelector('.home-blog-card video[data-blog-video-poster]');
            return video && video.classList.contains('is-ready') && video.readyState>=2;
          },null,{timeout:7000});
        }
        const blogIndex=await page.request.get(new URL('/blog',page.url()).toString());
        const blogIndexHtml=await blogIndex.text();
        if(!blogIndex.ok() || !blogIndexHtml.includes('data-blog-video-poster') ||
           !blogIndexHtml.includes('data-blog-youtube-thumbnail'))
          throw new Error(device.name+' full Blog index does not share featured media presentation');
        checks+=7;
        // Single uploaded-video articles: custom controls must actually work,
        // still offer a native fallback, and never change YouTube article embeds.
        if(device.name==='desktop' || device.name==='iphone-emulation'){
          const uploadedHref=await uploaded.locator('a.blog-card-media').getAttribute('href');
          const youtubeHref=await youtubeCard.locator('a.blog-card-media').getAttribute('href');
          const article=await context.newPage();
          try {
            const opened=await article.goto(new URL(uploadedHref,origin).toString(),
              {waitUntil:'networkidle',timeout:30000});
            if(!opened || opened.status()!==200)
              throw new Error(device.name+' video article unavailable');
            const numberedLists=await article.locator('.blog-sidebar-numbered').evaluateAll(lists=>lists.map(list=>({
              numbers:[...list.querySelectorAll('.blog-sidebar-position')].map(position=>position.textContent.trim()),
              aligned:[...list.querySelectorAll('li > a')].every(row=>{
                const [position,label,detail]=row.children;
                const title=label.getBoundingClientRect();
                const secondary=detail.getBoundingClientRect();
                return getComputedStyle(position).color!==getComputedStyle(label).color &&
                  parseFloat(getComputedStyle(position).fontSize)>parseFloat(getComputedStyle(label).fontSize) &&
                  position.getBoundingClientRect().right<=title.left &&
                  (row.classList.contains('blog-sidebar-story')
                    ? Math.abs(secondary.left-title.left)<1
                    : secondary.left>=title.right);
              }),
            })));
            if(numberedLists.length!==2 || numberedLists.some(list=>list.numbers.length<2 ||
               !list.aligned || !list.numbers.every((number,index)=>number===String(index+1).padStart(2,'0'))))
              throw new Error(device.name+' sidebar numbers, wrapping or category counts changed '+JSON.stringify(numberedLists));
            const player=article.locator('[data-blog-premium-player]');
            const articleVideo=player.locator('video[data-blog-player-video]');
            await article.waitForFunction(()=>
              document.querySelector('[data-blog-premium-player]')?.dataset.initialized==='true',
              null,{timeout:8000});
            const videoState=await player.evaluate(root=>{
              const video=root.querySelector('video');
              return {
                nativeControls:video.controls,paused:video.paused,autoplay:video.autoplay,
                stageWidth:root.getBoundingClientRect().width,
                rootWidth:document.documentElement.clientWidth,
                controlButtons:root.querySelectorAll('.blog-player-controls button').length,
                fullWidth:getComputedStyle(root).aspectRatio,
              };
            });
            if(videoState.nativeControls || !videoState.paused || videoState.autoplay ||
               videoState.controlButtons<4 || videoState.stageWidth>videoState.rootWidth+3 ||
               await player.locator('[data-blog-player-hud]').isHidden())
              throw new Error(device.name+' native player enhancement invalid '+JSON.stringify(videoState));
            const title=article.locator('.blog-article-content h1');
            const titleMetrics=await title.evaluate(heading=>{
              heading.textContent='From code changes to dependable releases';
              const style=getComputedStyle(heading),rect=heading.getBoundingClientRect();
              return {height:rect.height,line:parseFloat(style.lineHeight),width:rect.width,
                scrollWidth:heading.scrollWidth,wordBreak:style.wordBreak,
                pageWidth:document.documentElement.scrollWidth,viewport:document.documentElement.clientWidth};
            });
            if(titleMetrics.scrollWidth>titleMetrics.width+2 ||
               titleMetrics.pageWidth>titleMetrics.viewport+5 ||
               (device.name==='desktop' && titleMetrics.height>titleMetrics.line*1.35) ||
               titleMetrics.wordBreak!=='normal')
              throw new Error(device.name+' article headline wraps prematurely or overflows '+JSON.stringify(titleMetrics));

            const speed=player.locator('[data-blog-player-rate]');
            const enterFullscreen=player.locator('[data-blog-player-fullscreen]');
            const ghostStyle=await player.evaluate(root=>{
              const speed=root.querySelector('[data-blog-player-rate]');
              const fullscreen=root.querySelector('[data-blog-player-fullscreen]');
              const exit=root.querySelector('[data-blog-player-exit-fullscreen]');
              return {
                speedBackground:getComputedStyle(speed).backgroundColor,
                fullscreenBackground:getComputedStyle(fullscreen).backgroundColor,
                exitBackground:getComputedStyle(exit).backgroundColor,
                fullscreenText:fullscreen.textContent.trim(),
                exitText:exit.textContent.trim(),
                svgCount:fullscreen.querySelectorAll('svg').length,
              };
            });
            if([ghostStyle.speedBackground,ghostStyle.fullscreenBackground,
                ghostStyle.exitBackground].some(color=>color!=='rgba(0, 0, 0, 0)') ||
               ghostStyle.fullscreenText!=='' || ghostStyle.exitText!=='' ||
               ghostStyle.svgCount!==2)
              throw new Error(device.name+' ghost speed/fullscreen controls not icon-only '+JSON.stringify(ghostStyle));
            await speed.click();
            const rate=await articleVideo.evaluate(video=>video.playbackRate);
            if(Math.abs(rate-1.25)>.01)throw new Error(device.name+' playback speed control did not work');

            const trigger=player.locator('[data-blog-player-volume-trigger]');
            const popover=player.locator('[data-blog-player-volume-popover]');
            if(await popover.isVisible())throw new Error(device.name+' volume popup open before interaction');
            await trigger.click();
            if(!(await popover.isVisible()) ||
                await trigger.getAttribute('aria-expanded')!=='true')
              throw new Error(device.name+' volume popover did not open');
            const volumeInput=popover.locator('[data-blog-player-volume]');
            const volumeMetrics=await volumeInput.evaluate(input=>{
              const box=input.getBoundingClientRect();
              return {height:box.height,width:box.width,writingMode:getComputedStyle(input).writingMode,
                orientation:input.getAttribute('aria-orientation')};
            });
            if(volumeMetrics.height<=volumeMetrics.width*3 ||
               volumeMetrics.writingMode!=='vertical-lr' ||
               volumeMetrics.orientation!=='vertical')
              throw new Error(device.name+' volume slider not vertical '+JSON.stringify(volumeMetrics));
            await volumeInput.evaluate(input=>{
              input.value='0.3';
              input.dispatchEvent(new Event('input',{bubbles:true}));
            });
            const gain=await articleVideo.evaluate(video=>video.volume);
            if(Math.abs(gain-.3)>.051)throw new Error(device.name+' volume slider did not adjust playback');
            await popover.locator('[data-blog-player-mute]').click();
            if(!(await articleVideo.evaluate(video=>video.muted)))
              throw new Error(device.name+' mute action did not work');
            await popover.locator('[data-blog-player-mute]').press('Escape');
            if(await popover.isVisible() ||
               await trigger.getAttribute('aria-expanded')!=='false')
              throw new Error(device.name+' Escape did not close volume popup');
            checks+=5;

            const exitFullscreen=player.locator('[data-blog-player-exit-fullscreen]');
            if(await enterFullscreen.getAttribute('aria-label')!=='Enter full screen' ||
               await enterFullscreen.getAttribute('aria-pressed')!=='false' ||
               await exitFullscreen.isVisible() ||
               await enterFullscreen.locator('[data-blog-player-expand-icon]').isHidden())
              throw new Error(device.name+' premium fullscreen entry initial state invalid');
            if(device.name==='desktop'){
              await enterFullscreen.click();
              await article.waitForFunction(()=>
                document.fullscreenElement?.hasAttribute('data-blog-premium-player'),
                null,{timeout:7000});
              const expanded=await player.evaluate(root=>{
                const button=root.querySelector('[data-blog-player-exit-fullscreen]');
                const rect=root.getBoundingClientRect();
                return {
                  width:rect.width,height:rect.height,
                  viewportWidth:window.innerWidth,viewportHeight:window.innerHeight,
                  exitVisible:button.getBoundingClientRect().width>0 &&
                    getComputedStyle(button).visibility==='visible',
                  state:root.dataset.fullscreen,
                  brand:!!root.querySelector('.blog-player-brand'),
                  label:button.getAttribute('aria-label'),
                };
              });
              if(!expanded.exitVisible || expanded.state!=='true' ||
                 !(await exitFullscreen.evaluate(el=>document.activeElement===el)) ||
                 expanded.label!=='Exit full screen' ||
                 expanded.width<expanded.viewportWidth-3 ||
                 expanded.height<expanded.viewportHeight-3 ||
                 !expanded.brand ||
                 await enterFullscreen.getAttribute('aria-pressed')!=='true' ||
                 await enterFullscreen.locator('[data-blog-player-collapse-icon]').evaluate(el=>el.hasAttribute('hidden')))
                throw new Error('Premium full screen layout or exit state invalid '+JSON.stringify(expanded));
              await exitFullscreen.click();
              await article.waitForFunction(() => document.fullscreenElement===null &&
                document.querySelector('[data-blog-premium-player]')?.dataset.fullscreen==='false',
                null,{timeout:7000});
              if(await exitFullscreen.isVisible() ||
                 !(await enterFullscreen.evaluate(el=>document.activeElement===el)) ||
                 await enterFullscreen.getAttribute('aria-label')!=='Enter full screen' ||
                 await enterFullscreen.getAttribute('aria-pressed')!=='false' ||
                 await enterFullscreen.isHidden())
                throw new Error('Premium full screen button failed to restore its state');
              checks+=7;
            }
            if(device.name==='desktop'){
              await articleVideo.evaluate(video=>{video.muted=true;});
              await player.locator('[data-blog-player-center]').click();
              await article.waitForFunction(()=>{
                const video=document.querySelector('video[data-blog-player-video]');
                return !!video && (video.currentTime>0 || video.ended);
              },null,{timeout:7000});
              await articleVideo.evaluate(video=>video.pause());
              if(!(await articleVideo.evaluate(video=>video.paused)))
                throw new Error('Video cannot be paused from accessible controls');
            }
            checks+=8;

            const yPage=await article.goto(new URL(youtubeHref,origin).toString(),
              {waitUntil:'networkidle',timeout:30000});
            if(!yPage || yPage.status()!==200 ||
               await article.locator('iframe.post-public-youtube').count()!==1 ||
               await article.locator('[data-blog-premium-player]').count())
              throw new Error(device.name+' YouTube player was unexpectedly redesigned');
            const frameUrl=await article.locator('iframe.post-public-youtube').getAttribute('src');
            if(!frameUrl.startsWith('https://www.youtube-nocookie.com/embed/'))
              throw new Error(device.name+' YouTube embed URL changed');
            checks+=2;
          } finally {
            await article.close();
          }
        }
        const blogMetrics=await blogTrack.evaluate(track=>{
          const cards=[...track.querySelectorAll('.home-blog-card')];
          const rect=track.getBoundingClientRect();
          return {
            left:rect.left,right:rect.right,
            width:track.clientWidth,scrollWidth:track.scrollWidth,
            count:cards.length,
            visible:Math.round((track.clientWidth+1)/(cards[1].offsetLeft-cards[0].offsetLeft)),
            firstLink:cards[0].querySelector('h3 a')?.getAttribute('href'),
            lastLink:cards[9].querySelector('h3 a')?.getAttribute('href'),
          };
        });
        const expectedBlogCards=device.viewport.width>=1200?5:device.viewport.width>=1024?4:device.viewport.width>=720?3:device.viewport.width>=520?2:1;
        if(blogMetrics.visible!==expectedBlogCards || blogMetrics.left < -1 ||
           blogMetrics.right>device.viewport.width+4 ||
           blogMetrics.scrollWidth<=blogMetrics.width ||
           !blogMetrics.firstLink?.match(/\/[0-9]{9}_[a-z0-9-]+$/) ||
           !blogMetrics.lastLink?.match(/\/[0-9]{9}_[a-z0-9-]+$/))
          throw new Error(device.name+' blog responsive slider regression '+JSON.stringify(blogMetrics));
        const indicator=blog.locator('[data-home-blog-position]');
        if(!(await indicator.textContent()).startsWith('1–') ||
           !(await blog.locator('[data-home-blog-prev]').isDisabled()))
          throw new Error(device.name+' blog first position incorrect');
        await blog.locator('[data-home-blog-next]').click();
        await page.waitForFunction(()=>{
          const track=document.querySelector('[data-home-blog-track]');
          return track && track.scrollLeft>8;
        },null,{timeout:4000});
        if(await blog.locator('[data-home-blog-prev]').isDisabled())
          throw new Error(device.name+' blog Previous did not enable');
        await blogTrack.focus();
        await page.keyboard.press('ArrowLeft');
        await page.waitForFunction(()=>{
          const track=document.querySelector('[data-home-blog-track]');
          return track && track.scrollLeft<6;
        },null,{timeout:4000});
        checks+=7;
        // CTA buttons are real guest routes; full-bleed Advantage still aligns
        // its cards to the same global content container.
        const join=page.locator('#bambodia-join');
        const joinPanel=join.locator('.bambodia-join-panel');
        const advantage=page.locator('#bambodia-advantage');
        if(await join.count()!==1 || await advantage.count()!==1)
          throw new Error(device.name+' missing homepage CTA or Advantage section');
        const joinLink=join.getByRole('link',{name:/Join Now/i});
        const signInLink=join.getByRole('link',{name:/Sign In/i});
        if(!(await joinLink.isVisible()) || !(await signInLink.isVisible()) ||
           !(await joinLink.getAttribute('href')).includes('/register') ||
           !(await signInLink.getAttribute('href')).includes('/login'))
          throw new Error(device.name+' guest CTA links are missing or incorrect');
        const layout=await page.evaluate(()=>{
          const panel=document.querySelector('#bambodia-join .bambodia-join-panel');
          const section=document.querySelector('#bambodia-advantage');
          const cards=[...section.querySelectorAll('.bambodia-advantage-card')];
          const content=section.querySelector('.bambodia-advantage-inner');
          const bounds=el=>el.getBoundingClientRect();
          return {
            panelWidth:bounds(panel).width,
            advantageLeft:bounds(section).left,
            advantageRight:bounds(section).right,
            viewportWidth:document.documentElement.clientWidth,
            contentLeft:bounds(content).left,
            cardCount:cards.length,
            cardRight:Math.max(...cards.map(c=>bounds(c).right)),
            cardColumns:getComputedStyle(section.querySelector('.bambodia-advantage-grid')).gridTemplateColumns.split(' ').length,
            actionColumns:getComputedStyle(panel.querySelector('.bambodia-join-actions')).gridTemplateColumns.split(' ').length,
            advantageRadius:getComputedStyle(section).borderTopLeftRadius,
            joinRadius:getComputedStyle(document.querySelector('#bambodia-join')).borderTopLeftRadius,
            joinPanelRadius:getComputedStyle(panel).borderTopLeftRadius,
            joinLeft:bounds(document.querySelector('#bambodia-join')).left,
            joinRight:bounds(document.querySelector('#bambodia-join')).right,
            footerStart:document.querySelector('footer.site-footer')?.getBoundingClientRect().top,
            joinStart:bounds(document.querySelector('#bambodia-join')).top,
            joinEnd:bounds(document.querySelector('#bambodia-join')).bottom,
            advStart:bounds(section).top,
            advEnd:bounds(section).bottom,
            jobsEnd:bounds(document.querySelector('#bambodia-jobs')).bottom,
            iconAlignment:[...panel.querySelectorAll('.bambodia-join-button')].every(link=>{
              const icon=link.querySelector('svg');
              const labelText=link.textContent.trim();
              const box=bounds(link), svg=bounds(icon);
              return svg.width<=17 && Math.abs((svg.top+svg.height/2)-(box.top+box.height/2))<=4
                && link.getAttribute('href') && labelText.length>0;
            }),
          };
        });
        const expectedAdvantageColumns=device.viewport.width>720?3:1;
        if(layout.advantageLeft!==0 || Math.abs(layout.advantageRight-layout.viewportWidth)>4 ||
           layout.cardCount!==3 || layout.cardColumns!==expectedAdvantageColumns ||
           layout.actionColumns!==2 || layout.cardRight>layout.viewportWidth+4 ||
           layout.contentLeft<-1 || layout.panelWidth>layout.viewportWidth+4 ||
           layout.advantageRadius!=='0px' || layout.joinRadius!=='0px' ||
           layout.joinPanelRadius!=='0px' || Math.abs(layout.joinLeft)>1 ||
           Math.abs(layout.joinRight-layout.viewportWidth)>4 || !layout.iconAlignment ||
           layout.advStart < layout.jobsEnd-1 || layout.joinEnd > layout.footerStart+1 ||
           Math.abs(layout.joinEnd-layout.footerStart)>2 ||
           layout.joinStart < layout.advEnd-1)
          throw new Error(device.name+' CTA/Advantage responsive regression '+JSON.stringify(layout));
        if(await advantage.getByText(/escrow|instant khqr|verified cambodian entities|enforceable digital contracts/i).count())
          throw new Error(device.name+' unavailable service claims were introduced');
        const advantageContainer=await page.locator('#bambodia-advantage .bambodia-advantage-inner').evaluate(el=>{const rect=el.getBoundingClientRect();return {left:rect.left,right:rect.right};});
        const navContainer=await page.locator('.site-header .container').first().evaluate(el=>{const rect=el.getBoundingClientRect();return {left:rect.left,right:rect.right};});
        if(Math.abs(advantageContainer.left-navContainer.left)>3 ||
           Math.abs(advantageContainer.right-navContainer.right)>3)
          throw new Error(device.name+' Advantage inner content no longer matches global layout');
        checks+=6;
        await page.screenshot({path:out+'/'+device.name+'-homepage.png',fullPage:true});
        const compactHeader=await page.locator('.site-header').evaluate(el=>{
          const logo=el.querySelector('.brand-logo-pair');
          return {
            height:el.getBoundingClientRect().height,
            logoCount:logo?.querySelectorAll('img').length ?? 0,
          };
        });
        if(compactHeader.logoCount!==2 || (device.name==='desktop' && compactHeader.height>64))
          throw new Error(device.name+' inconsistent compact header or logo pair '+JSON.stringify(compactHeader));
        const publicMenu=page.locator('.site-header .profile-dropdown');
        await publicMenu.locator('summary').click();
        const menuLinks=publicMenu.locator('.profile-panel > a');
        if((await menuLinks.count())!==2)
          throw new Error(device.name+' guest profile links are missing');
        for(const name of ['Sign In','Sign Up']){
          const entry=publicMenu.getByRole('link',{name});
          if(!(await entry.isVisible()) || !(await entry.locator('svg').isVisible()))
            throw new Error(device.name+' icon or label missing for '+name);
        }
        for(const theme of ['light','dark']){
          const metrics=await page.evaluate(theme=>{
            document.documentElement.dataset.theme=theme;
            const pair=document.querySelector('.site-header .brand-logo-pair');
            const asset=pair?.querySelector(theme==='dark'?'.brand-logo-dark':'.brand-logo-light');
            const other=pair?.querySelector(theme==='dark'?'.brand-logo-light':'.brand-logo-dark');
            const label=document.querySelector('.profile-panel [data-theme-label]');
            const s=getComputedStyle(label);
            return {
              assetVisible:asset && getComputedStyle(asset).display!=='none',
              loaded:asset && asset.complete && asset.naturalWidth>0,
              otherHidden:other && getComputedStyle(other).display==='none',
              labelHeight:label.getBoundingClientRect().height,
              lineHeight:parseFloat(s.lineHeight),
              whiteSpace:s.whiteSpace,
            };
          },theme);
          if(!metrics.assetVisible || !metrics.loaded || !metrics.otherHidden ||
             metrics.whiteSpace!=='nowrap' || metrics.labelHeight>metrics.lineHeight+2)
            throw new Error(device.name+' theme logo/label issue '+theme+' '+JSON.stringify(metrics));
        }
        if(device.name==='desktop'){
          // An SVG can have naturalWidth even if its embedded lettering fails to render.
          // Check actual rasterized pixels in the brand mark and light wordmark.
          const logoPixels=await page.evaluate(async ()=>{
            const img=document.querySelector('.site-header .brand-logo-dark');
            await img.decode();
            const canvas=document.createElement('canvas');
            canvas.width=550;canvas.height=144;
            const context=canvas.getContext('2d');
            context.drawImage(img,0,0,550,144);
            const data=context.getImageData(0,0,550,144).data;
            let lightWordmark=0,goldSymbol=0;
            for(let y=10;y<140;y+=4){
              for(let x=0;x<550;x+=4){
                const n=(y*550+x)*4;
                const red=data[n],green=data[n+1],blue=data[n+2],alpha=data[n+3];
                if(alpha<128)continue;
                if(x>118 && red>205 && green>205 && blue>205)lightWordmark++;
                if(x<105 && red>170 && green>85 && blue<175)goldSymbol++;
              }
            }
            return {lightWordmark,goldSymbol};
          });
          if(logoPixels.lightWordmark<100 || logoPixels.goldSymbol<35)
            throw new Error('Dark-theme logo has unreadable letters or missing authentic gold mark '+JSON.stringify(logoPixels));
        }
        // Restore the persisted theme before continuing the existing browser tests.
        await page.evaluate(()=>{document.documentElement.dataset.theme=localStorage.getItem('bambodia-theme')||'light';});
        await publicMenu.locator('summary').click();

        // Categories own the four marketplace types; language is in the header.
        if(await page.locator('.nav-marketplace-links').count())
          throw new Error(device.name+' duplicate marketplace type links remain in the header');
        const headerLanguage=page.locator('.site-header .nav-language-menu');
        if(!(await headerLanguage.locator('summary .locale-flag').isVisible()))
          throw new Error(device.name+' active language flag missing in header');
        const selectedLanguageLabel=await headerLanguage.locator('summary').getAttribute('aria-label');
        if(!selectedLanguageLabel?.includes('Language:'))
          throw new Error(device.name+' language flag lost its accessible selected-language name');
        if(await headerLanguage.locator('.language-options form button[name="locale"]').count()!==8)
          throw new Error(device.name+' existing language options were changed');
        if(!(await page.locator('.site-nav .nav-category-menu summary svg').isVisible()))
          throw new Error(device.name+' category grid icon is not visible');

        const geometry=await page.evaluate(()=>{
          const box=selector=>{
            const node=document.querySelector(selector);
            if(!node)return null;
            const r=node.getBoundingClientRect();
            return {left:r.left,right:r.right,centerY:(r.top+r.bottom)/2,
              visible:getComputedStyle(node).display!=='none'};
          };
          return {
            headerHeight:document.querySelector('.site-header').getBoundingClientRect().height,
            documentWidth:document.documentElement.scrollWidth,
            controls:[
              box('.site-header .site-nav>.brand'),
              box('.site-header .nav-category-trigger'),
              box('.site-header .nav-mobile-search-trigger'),
              box('.site-header .nav-language-menu summary'),
              box('.site-header .profile-trigger')
            ],
            desktopSearch:box('.site-header .nav-search'),
            mobileSearch:box('.site-header .nav-mobile-search'),
            languageName:box('.site-header .nav-language-menu .language-current'),
          };
        });
        if(geometry.documentWidth>device.viewport.width+5)
          throw new Error(device.name+' header horizontal overflow '+JSON.stringify(geometry));
        if(device.viewport.width<=720){
          const controls=geometry.controls;
          if(geometry.headerHeight>80 || controls.some(x=>!x?.visible)
             || geometry.desktopSearch?.visible || !geometry.mobileSearch?.visible
             || geometry.languageName?.visible)
            throw new Error(device.name+' expected a single-row compact header '+JSON.stringify(geometry));
          for(let i=1;i<controls.length;i++){
            if(controls[i-1].right>controls[i].left+3)
              throw new Error(device.name+' mobile controls collide '+JSON.stringify(controls));
          }
          if(Math.max(...controls.map(x=>x.centerY))-Math.min(...controls.map(x=>x.centerY))>12)
            throw new Error(device.name+' mobile controls wrapped '+JSON.stringify(controls));
          await page.locator('.nav-mobile-search-trigger').click();
          if(!(await page.locator('#mobile-marketplace-query').isVisible()))
            throw new Error(device.name+' search icon did not open input panel');
          const searchBounds=await page.locator('.nav-mobile-search-panel').boundingBox();
          if(!searchBounds || searchBounds.x < -3 ||
             searchBounds.x+searchBounds.width > device.viewport.width+3)
            throw new Error(device.name+' mobile search panel leaves viewport '+JSON.stringify(searchBounds));
          await page.locator('#mobile-marketplace-query').fill('Browser QA');
          await page.locator('.nav-mobile-search-form button').click();
          await page.waitForLoadState('networkidle');
          if(!page.url().includes('/search') || !page.url().includes('q=Browser'))
            throw new Error(device.name+' mobile search was not submitted');
          await page.goto(origin+'/',{waitUntil:'networkidle'});
        }else if(geometry.mobileSearch?.visible || !geometry.desktopSearch?.visible
                || geometry.languageName?.visible){
          throw new Error(device.name+' desktop search/flag-only visibility is wrong '+JSON.stringify(geometry));
        }

        await page.locator('.nav-category-menu summary').click();
        const categoryBounds=await page.locator('.nav-category-panel').boundingBox();
        if(!categoryBounds || categoryBounds.x < -3 ||
           categoryBounds.x+categoryBounds.width > device.viewport.width+3)
          throw new Error(device.name+' category dropdown leaves viewport '+JSON.stringify(categoryBounds));
        if(!(await page.locator('.nav-category-panel .nav-category-entry')
          .getByText('Browser QA Consulting Category').isVisible()))
          throw new Error(device.name+' active category missing');
        if(await page.locator('.nav-category-panel').getByText('Hidden Browser QA Category').count())
          throw new Error(device.name+' inactive category leaked');
        await page.locator('.nav-category-entry').getByText('Browser QA Consulting Category').click();
        await page.waitForLoadState('networkidle');
        if(!page.url().includes('category=') || !page.url().includes('type=service'))
          throw new Error(device.name+' category selection failed');
        checks+=10;

        await page.goto(origin+'/',{waitUntil:'networkidle'});
        const footer=page.locator('.footer-actions');
        if(await footer.locator('.language-menu').count())
          throw new Error(device.name+' language switcher must not be duplicated in footer');
        const social=await footer.locator('.footer-social a').evaluateAll(anchors=>anchors.map(x=>({
          top:x.getBoundingClientRect().top,
          background:getComputedStyle(x).backgroundColor,
        })));
        if(social.length!==2 || Math.abs(social[0].top-social[1].top)>3
            || social.some(x=>x.background!=='rgba(0, 0, 0, 0)'))
          throw new Error(device.name+' footer social layout broken '+JSON.stringify(social));
        const footerColumns=await page.locator('.footer-columns').evaluate(el=>
          getComputedStyle(el).gridTemplateColumns.trim().split(/\s+/).length);
        if(footerColumns!==(device.viewport.width>1020?4:2))
          throw new Error(device.name+' responsive footer grid has '+footerColumns+' columns');
        // The Policy Center is a legal resource, not a user-account tool.
        const footerOrganization=await page.locator('.footer-columns').evaluate(el=>{
          const sections=[...el.children];
          const users=sections[2],legal=sections[3];
          return {
            usersHeading:users?.querySelector('h3')?.textContent.trim(),
            legalHeading:legal?.querySelector('h3')?.textContent.trim(),
            usersHasPolicy:!!users?.querySelector('a[href*="/policy-center"]'),
            usersHasSupport:!!users?.querySelector('a[href*="/support-center"]'),
            legalPolicyLink:legal?.querySelector('a[href*="/policy-center"]')?.getAttribute('href'),
            legalPolicyCount:legal?.querySelectorAll('a[href*="/policy-center"]').length||0,
            termsHref:[...legal?.querySelectorAll('a')||[]]
              .find(a=>a.textContent.trim()==='Terms of Service')?.getAttribute('href')||null,
            emailLabels:[...users?.querySelectorAll('a[href^="mailto:"]')||[]]
              .map(a=>a.textContent.trim())
          };
        });
        if(footerOrganization.usersHeading!=='For Users' ||
           footerOrganization.legalHeading!=='Legal & Policies' ||
           footerOrganization.usersHasPolicy ||
           !footerOrganization.usersHasSupport ||
           footerOrganization.legalPolicyCount!==1 ||
           !footerOrganization.legalPolicyLink?.includes('/policy-center') ||
           footerOrganization.emailLabels.some(x=>x!=='Email Support'))
          throw new Error(device.name+' footer legal/user grouping mismatch '+
            JSON.stringify(footerOrganization));
        // A newer "terms"-category review policy must never be presented as
        // the canonical Terms of Service.
        if(footerOrganization.termsHref &&
           !/^\/policies\/[0-9]{8}-terms-of-service$/.test(
             new URL(footerOrganization.termsHref,origin).pathname))
          throw new Error(device.name+' footer Terms of Service targets a different policy '+
            footerOrganization.termsHref);


        const footerLayout=await page.evaluate(()=>{
          const footer=document.querySelector('.site-footer');
          const bounds=(selector)=>{
            const node=footer?.querySelector(selector);if(!node)return null;
            const box=node.getBoundingClientRect();
            return {left:box.left,right:box.right,centerY:(box.top+box.bottom)/2};
          };
          const logo=footer.querySelector('.footer-brand');
          const logoImages=[...logo.querySelectorAll('.brand-logo-pair img')];
          return {
            legacyBadge:!!footer.querySelector('.footer-brand .brand-mark'),
            logoImages:logoImages.map(img=>({src:img.getAttribute('src'),naturalWidth:img.naturalWidth})),
            themeVisibility:(()=>{
              const root=document.documentElement;
              const initial=root.dataset.theme;
              const visible=(theme)=>{
                root.dataset.theme=theme;
                return logoImages.filter(img=>
                  getComputedStyle(img).display!=='none' &&
                  img.getBoundingClientRect().width>0).map(img=>img.getAttribute('src'));
              };
              try{return {light:visible('light'),dark:visible('dark')};}
              finally{root.dataset.theme=initial;}
            })(),
            copyright:bounds('.footer-copyright'),
            social:bounds('.footer-actions'),
            copyrightRowDirection:getComputedStyle(footer.querySelector('.footer-bottom')).flexDirection,
            width:document.documentElement.scrollWidth
          };
        });
        if(footerLayout.legacyBadge || footerLayout.logoImages.length!==2 ||
           !footerLayout.logoImages.some(x=>x.src.includes('bambodia-logo.webp')) ||
           !footerLayout.logoImages.some(x=>x.src.includes('bambodia-logo-dark.svg')) ||
           footerLayout.themeVisibility.light.length!==1 ||
           !footerLayout.themeVisibility.light[0].includes('bambodia-logo.webp') ||
           footerLayout.themeVisibility.dark.length!==1 ||
           !footerLayout.themeVisibility.dark[0].includes('bambodia-logo-dark.svg'))
          throw new Error(device.name+' duplicate/missing footer logo in light or dark mode '+JSON.stringify(footerLayout));
        if(footerLayout.copyrightRowDirection!=='row' ||
           Math.abs(footerLayout.copyright.centerY-footerLayout.social.centerY)>12 ||
           footerLayout.copyright.right>footerLayout.social.left+3 ||
           footerLayout.width>device.viewport.width+5)
          throw new Error(device.name+' copyright/social must remain one row '+JSON.stringify(footerLayout));

        // Footer palette must change in both directions without replacing the
        // footer logo, its links, its column grid or the compact copyright row.
        const footerPalette=await page.evaluate(()=>{
          const root=document.documentElement;
          const initial=root.dataset.theme;
          const footer=document.querySelector('footer.site-footer');
          const band=footer.querySelector('.footer-bottom-band');
          const link=footer.querySelector('.footer-columns a:not(.brand)');
          // Freeze the decorative link-color transition only while sampling
          // computed theme colors; otherwise the immediate dark snapshot may
          // observe the first frame of a 160ms light-to-dark transition.
          const previousTransition=link.style.transition;
          link.style.transition='none';
          const snapshot=(theme)=>{
            root.dataset.theme=theme;
            return {
              main:getComputedStyle(footer).backgroundColor,
              bottom:getComputedStyle(band).backgroundColor,
              link:getComputedStyle(link).color,
              separator:getComputedStyle(band).borderTopColor,
              bandWidth:band.getBoundingClientRect().width,
              viewportWidth:document.documentElement.clientWidth,
            };
          };
          try{return {light:snapshot('light'),dark:snapshot('dark')};}
          finally{
            root.dataset.theme=initial;
            link.style.transition=previousTransition;
          }
        });
        if(footerPalette.light.main!=='rgb(241, 245, 251)' ||
           footerPalette.light.bottom!=='rgb(230, 237, 247)' ||
           footerPalette.light.link!=='rgb(82, 103, 130)' ||
           footerPalette.light.separator!=='rgb(207, 218, 232)' ||
           footerPalette.dark.main!=='rgb(17, 29, 48)' ||
           footerPalette.dark.bottom!=='rgb(11, 20, 36)' ||
           footerPalette.dark.link!=='rgb(182, 199, 223)' ||
           footerPalette.dark.separator!=='rgb(42, 60, 84)' ||
           Math.abs(footerPalette.light.bandWidth-footerPalette.light.viewportWidth)>3 ||
           Math.abs(footerPalette.dark.bandWidth-footerPalette.dark.viewportWidth)>3)
          throw new Error(device.name+' public footer two-tone palette or full-width band mismatch '+JSON.stringify(footerPalette));
        checks+=4;

        const backToTop=page.locator('[data-back-to-top]');
        if(await backToTop.isVisible())
          throw new Error(device.name+' Back to Top should be hidden at page start');
        await page.evaluate(()=>window.scrollTo({top:document.documentElement.scrollHeight,behavior:'instant'}));
        await page.waitForFunction(()=>window.scrollY>360,{timeout:3000}).catch(()=>{
          throw new Error(device.name+' homepage is unexpectedly not scrollable');
        });
        await backToTop.waitFor({state:'visible',timeout:3000});
        const floatBounds=await backToTop.boundingBox();
        const arrowOnly={
          svg:await backToTop.locator('svg').count(),
          text:await backToTop.innerText(),
          label:await backToTop.getAttribute('aria-label'),
          title:await backToTop.getAttribute('title'),
        };
        if(!floatBounds || floatBounds.width<40 || floatBounds.width>64 ||
           floatBounds.height<40 || floatBounds.height>64 ||
           arrowOnly.svg!==1 || arrowOnly.text.trim()!=='' ||
           arrowOnly.label!=='Back to top' || arrowOnly.title!=='Back to top' ||
           await backToTop.locator('.back-to-top-label').count()!==0)
          throw new Error(device.name+' Back to Top must be one compact, accessible SVG arrow '+JSON.stringify({floatBounds,arrowOnly}));
        const socialBounds=await footer.boundingBox();
        if(floatBounds && socialBounds && socialBounds.y<device.viewport.height &&
           floatBounds.y+floatBounds.height>socialBounds.y-4)
          throw new Error(device.name+' Back to Top overlaps footer social links');
        await backToTop.click();
        await page.waitForFunction(()=>window.scrollY<20,null,{timeout:7000});
        await backToTop.waitFor({state:'hidden',timeout:3000});
        checks+=8;

      }
      if(path==='/search'){
        if(!(await page.getByText('Browser QA Published Service').first().isVisible()))
          throw new Error(device.name+' marketplace missing published service');
      }
      if(['/login','/register','/forgot-password'].includes(path)){
        if(await page.locator('.auth-brand').count())
          throw new Error(device.name+' '+path+' unexpectedly renders brand outside auth modal');
        if(await page.locator('.auth-card > .auth-tools:last-child').count()!==1)
          throw new Error(device.name+' '+path+' must place the toolbar at the bottom inside the auth card');
        if(!(await page.locator('.auth-tools .auth-home-tool svg').isVisible()))
          throw new Error(device.name+' '+path+' missing Home SVG');
        if(!(await page.locator('.auth-tools [data-theme-toggle]').isVisible()))
          throw new Error(device.name+' '+path+' missing theme control');
        if(!(await page.locator('.auth-tools .language-menu summary > svg').isVisible()))
          throw new Error(device.name+' '+path+' missing language globe SVG');
        const authTools=await page.locator('.auth-tools .auth-tool-icon').evaluateAll(controls=>controls.map(control=>{
          const style=getComputedStyle(control);
          const bounds=control.getBoundingClientRect();
          return {
            background:style.backgroundColor, border:style.borderTopWidth, shadow:style.boxShadow,
            width:bounds.width, height:bounds.height, visibleIcons: [...control.querySelectorAll('svg')]
              .filter(svg=>svg.getBoundingClientRect().width>0).length,
          };
        }));
        if(authTools.length!==3 || authTools.some(control=>control.background!=='rgba(0, 0, 0, 0)' ||
           control.border!=='0px' || control.shadow!=='none' || control.width<44 || control.height<44 || control.visibleIcons!==1))
          throw new Error(device.name+' '+path+' auth toolbar controls must be background-free icons with 44px targets');
      }
      if(path==='/register'){
        if(!(await page.locator('input[name="terms_accepted"][required]').isVisible()))
          throw new Error(device.name+' registration Terms checkbox is missing');
        const consent=page.locator('.auth-terms');
        for(const [name,policyPath] of [
          ['Terms of Service','/policies/91204896-terms-of-service'],
          ['Privacy Policy','/policies/21879964-privacy-policy'],
        ]){
          const policyLink=consent.getByRole('link',{name,exact:true});
          if(!(await policyLink.isVisible()) ||
             new URL(await policyLink.getAttribute('href'),origin).pathname!==policyPath)
            throw new Error(device.name+' registration must link to the published '+name);
        }
      }
      if(path==='/jobs'){
        const jobRows=page.locator('.bambodia-job-list .bambodia-job-row');
        if(await jobRows.count()!==1)
          throw new Error(device.name+' public jobs directory must show approved rows');
        if(await page.locator('.marketplace-jobs-grid').count())
          throw new Error(device.name+' legacy job grid still renders on /jobs');
        const jobLink=jobRows.first().locator('.bambodia-job-button');
        if(!(await jobLink.isVisible()) ||
           !(await jobLink.getAttribute('href')).includes('/jobs/'))
          throw new Error(device.name+' job action must link to genuine detail page');
        const geometry=await jobRows.first().evaluate(row=>({
          right:row.getBoundingClientRect().right,
          left:row.getBoundingClientRect().left,
          avatar:row.querySelector('.bambodia-job-avatar')?.getBoundingClientRect().width,
          budget:row.querySelector('.bambodia-job-budget strong')?.textContent,
        }));
        if(geometry.right>device.viewport.width+4 || geometry.left < -1 ||
           geometry.avatar<44 || !geometry.budget?.includes('$240.00'))
          throw new Error(device.name+' responsive job row overflow '+JSON.stringify(geometry));
        checks+=3;
      }
      if(path==='/creators'){
        const directoryGrid=page.locator('.public-creator-grid--directory');
        const density=await directoryGrid.evaluate(grid=>({
          columns:getComputedStyle(grid).gridTemplateColumns.split(' ').length,
          cards:[...grid.children].filter(card=>card.getClientRects().length).length,
        }));
        if(density.columns!==creatorColumns(device.viewport.width) || density.cards!==10)
          throw new Error(device.name+' public directory should show all 10 cards on the page');
        const creatorCard=page.locator('.public-creator-grid--directory .public-creator-card')
          .filter({hasText:'Browser QA Creator'}).first();
        if(!(await creatorCard.getByText('Original full-stack Laravel consulting',{exact:false}).isVisible())
          || !(await creatorCard.locator('.public-creator-avatar').isVisible())
          || !(await creatorCard.getByRole('link',{name:/approved listings?/}).isVisible())
          || !(await creatorCard.locator('.public-creator-badge-rail').isVisible()))
          throw new Error(device.name+' missing public directory card details or badges');
        const country=creatorCard.getByRole('button',{name:'Cambodia',exact:true});
        const fullLocation=creatorCard.locator('.public-creator-location-detail');
        if(!(await country.isVisible()) || await fullLocation.isVisible())
          throw new Error(device.name+' card should initially show only the country');
        if(device.mobile) await country.tap();
        else await country.hover();
        if(!(await fullLocation.isVisible()) ||
           (await fullLocation.textContent()).trim()!=='Sangkat Svay Por, A Test Province With a Very Long Name for Responsive Checks, Cambodia')
          throw new Error(device.name+' the full public location should be available on hover or tap');
        await country.press('Escape');
        if(await fullLocation.isVisible())
          throw new Error(device.name+' Escape should dismiss the location detail');
        const shortCard=directoryGrid.locator('.public-creator-card').filter({has:page.getByRole('heading',{name:'Browser QA Designer',exact:true})});
        if((await shortCard.locator('.public-creator-location').textContent()).trim()!=='Cambodia' ||
           await shortCard.locator('.public-creator-location-trigger').count())
          throw new Error(device.name+' a country-only profile should not have an empty location disclosure');
        if(density.columns>1){
          const longBadgeTop=await creatorCard.locator('.public-creator-badge-rail').evaluate(el=>el.getBoundingClientRect().top);
          const shortBadgeTop=await shortCard.locator('.public-creator-badge-rail').evaluate(el=>el.getBoundingClientRect().top);
          if(Math.abs(longBadgeTop-shortBadgeTop)>1)
            throw new Error(device.name+' badge rows should align across cards with different text or badge counts');
        }
        checks++;
      }
    }
    // Real approved Product, Project, Service and Freelance detail routes.
    // Test the same layout on desktop, tablet and both mobile emulations.
    for(const kind of ['product','project','service','freelance']){
      const listPath='/search?type='+kind;
      const listResponse=await page.goto(origin+listPath,{waitUntil:'networkidle'});
      if(listResponse?.status()!==200)
        throw new Error(device.name+' '+kind+' listing search failed with '+listResponse?.status());
      const filterForm=page.locator('.marketplace-filter-sidebar form.marketplace-filter-form');
      if(!(await filterForm.isVisible()))
        throw new Error(device.name+' '+kind+' premium search sidebar missing');
      const result=kind==='project'
        ? page.locator('article.marketplace-card').filter({hasText:'Browser QA Related Project 08'})
            .locator('a.marketplace-card-art')
        : page.locator('article.marketplace-card a.marketplace-card-art').first();
      if(!(await result.isVisible()))
        throw new Error(device.name+' '+kind+' original approved QA listing not found');
      const detailHref=await result.getAttribute('href');
      const detailResponse=await page.goto(detailHref,{waitUntil:'networkidle'});
      if(detailResponse?.status()!==200)
        throw new Error(device.name+' '+kind+' detail failed with '+detailResponse?.status());
      const primary=page.locator('.premium-detail-layout');
      const preview=primary.locator('.premium-showcase');
      const aside=primary.locator('aside.premium-detail-sidebar');
      if(!(await primary.isVisible())||!(await preview.isVisible())||!(await aside.isVisible()))
        throw new Error(device.name+' '+kind+' premium detail split layout missing');
      if(await page.locator('.marketplace-breadcrumb').count() ||
         await page.locator('.premium-detail-intro').count())
        throw new Error(device.name+' '+kind+' old duplicate breadcrumb/header visible');
      const lowerTitle=primary.locator('.premium-detail-below-title');
      const floating=preview.locator('.premium-detail-floating-type');
      if(!(await lowerTitle.isVisible()) || !(await floating.isVisible()) ||
         await page.locator('.save-star').count() ||
         await page.locator('.premium-detail-tabs a[href*="/comments"]').count() ||
         await page.locator('.premium-detail-tabs a[href*="/support"]').count())
        throw new Error(device.name+' '+kind+' new guest detail layout is incomplete');
      const structure=await page.evaluate(()=>{
        const preview=document.querySelector('.premium-showcase').getBoundingClientRect();
        const title=document.querySelector('.premium-detail-below-title').getBoundingClientRect();
        const label=document.querySelector('.premium-detail-floating-type').getBoundingClientRect();
        return {titleTop:title.top,previewBottom:preview.bottom,labelLeft:label.left,previewLeft:preview.left,
          titleHeight:title.height,right:title.right,viewport:document.documentElement.clientWidth};
      });
      if(structure.titleTop < structure.previewBottom-3 || structure.titleHeight<24 ||
         structure.right>structure.viewport+3 ||
         structure.labelLeft < structure.previewLeft-1)
        throw new Error(device.name+' '+kind+' title placement or label regression '+JSON.stringify(structure));
      checks+=3;
      const mediaGeometry=await preview.evaluate(stage=>{
        const box=stage.getBoundingClientRect();
        const child=stage.querySelector('.premium-detail-media-content');
        const media=child?.getBoundingClientRect();
        const style=getComputedStyle(stage);
        return {
          width:box.width,height:box.height,
          ratio:box.width/box.height,
          childWidth:media?.width,childHeight:media?.height,
          overflow:style.overflow,animation:style.animationName,
          scrollWidth:document.documentElement.scrollWidth,
          viewport:window.innerWidth,
        };
      });
      if(!await preview.evaluate(node=>node.classList.contains('premium-detail-media')) ||
         Math.abs(mediaGeometry.ratio-16/9)>0.08 ||
         mediaGeometry.width<200 || mediaGeometry.childWidth<mediaGeometry.width-5 ||
         mediaGeometry.childHeight<mediaGeometry.height-5 ||
         mediaGeometry.scrollWidth>mediaGeometry.viewport+5)
        throw new Error(device.name+' '+kind+' featured media aspect/overflow '+JSON.stringify(mediaGeometry));
      if(kind==='project'){
        const publisher=page.locator('#publisher.premium-side-creator');
        if(!(await publisher.isVisible()) ||
           await page.locator('#seller').count() ||
           await page.getByRole('heading',{name:'About the creator'}).count())
          throw new Error(device.name+' project must use a single sidebar creator panel');
        const creatorTab=page.locator('.premium-detail-tabs a[href="#publisher"]');
        const profileLink=publisher.locator('.premium-side-creator-name');
        if(!(await creatorTab.isVisible()) || !(await profileLink.isVisible()))
          throw new Error(device.name+' publisher sidebar or Creator tab has no valid profile link');
        const publisherLayout=await publisher.evaluate(panel=>{
          const bounds=selector=>panel.querySelector(selector).getBoundingClientRect();
          const avatar=bounds('.listing-publisher-avatar');
          const identity=bounds('.listing-publisher-identity');
          const details=bounds('.listing-publisher-details');
          const meta=bounds('.listing-publisher-meta');
          return avatar.width>=56 && Math.abs(avatar.width-avatar.height)<1 &&
            avatar.right<=details.left && identity.bottom<=meta.top &&
            Math.abs(meta.width-identity.width)<1 &&
            !panel.querySelector('.freelancer-showcase-card');
        });
        if(!publisherLayout)
          throw new Error(device.name+' listing publisher sidebar layout is incorrect');
        const location=publisher.locator('.listing-publisher-location');
        const locationTrigger=location.getByRole('button');
        const locationDetail=location.getByRole('tooltip',{includeHidden:true});
        const skills=publisher.locator('.listing-publisher-skills');
        await skills.scrollIntoViewIfNeeded();
        await publisher.locator('.listing-publisher-skills[data-scrolling]').waitFor();
        const marquee=await skills.evaluate(line=>({
          distance:parseFloat(line.style.getPropertyValue('--publisher-overflow')),
          animation:getComputedStyle(line.firstElementChild).animationName,
        }));
        if(marquee.distance<=0 || marquee.animation!=='listing-publisher-scroll')
          throw new Error(device.name+' long publisher skill text did not scroll');
        await page.emulateMedia({reducedMotion:'reduce'});
        await publisher.locator('.listing-publisher-skills:not([data-scrolling])').waitFor();
        if(await skills.locator('span').evaluate(text=>getComputedStyle(text).animationName)!=='none')
          throw new Error(device.name+' publisher scroll ignored reduced motion');
        await page.emulateMedia({reducedMotion:'no-preference'});
        await location.locator('[data-publisher-country]').waitFor();
        if(await location.locator('[data-publisher-province-country]').isVisible() ||
           await location.locator('[data-publisher-country]').textContent()!=='Cambodia')
          throw new Error(device.name+' publisher location did not fall back to the country');
        if(device.mobile) await locationTrigger.tap();
        else await locationTrigger.hover();
        await locationDetail.waitFor();
        if(!(await locationDetail.textContent()).includes('Sangkat Svay Por, A Test Province'))
          throw new Error(device.name+' publisher location popup omitted the author’s public location');
        if(device.mobile) await locationTrigger.tap();
        else await page.keyboard.press('Escape');
        await locationDetail.waitFor({state:'hidden'});
        checks+=5;
        const profileHref=await profileLink.getAttribute('href');
        if(!/^https?:\/\/[^/]+\/creators\/[0-9]{8}$/.test(profileHref??''))
          throw new Error(device.name+' invalid public creator profile URL: '+profileHref);
        const profileResponse=await page.request.get(profileHref);
        if(profileResponse.status()!==200 ||
           !(await profileResponse.text()).includes('Creator achievements'))
          throw new Error(device.name+' listing publisher profile does not resolve publicly');
        checks+=4;
        const youtube=preview.locator('[data-featured-youtube-play]');
        if(!(await youtube.isVisible()) || await preview.locator('iframe').count())
          throw new Error(device.name+' YouTube must be click-to-load and third-party free by default');
        await youtube.click();
        const frame=preview.locator('iframe.premium-detail-youtube');
        if(!(await frame.count()) ||
           !(await frame.getAttribute('src')).startsWith('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'))
          throw new Error(device.name+' YouTube player did not load after a deliberate click');
      }
      const relatedGrid=page.locator('.premium-related-grid');
      if(kind==='project'){
        const grid=await relatedGrid.evaluate(node=>{
          const style=getComputedStyle(node);
          return {count:node.querySelectorAll('.marketplace-card').length,
            columns:style.gridTemplateColumns.split(' ').length,
            visible:[...node.querySelectorAll('.marketplace-card')]
              .filter(card=>getComputedStyle(card).display!=='none').length,
            right:node.getBoundingClientRect().right,
            viewport:window.innerWidth};
        });
        const cols=device.viewport.width>1100?4:device.viewport.width>610?2:1;
        if(grid.count!==8 || grid.columns!==cols || grid.visible!==cols*2 ||
           grid.right>grid.viewport+5)
          throw new Error(device.name+' related grid must be 4/2/1 columns and two rows '+JSON.stringify(grid));
      }
      if(device.name==='desktop'){
        const motion=await preview.evaluate(node=>{
          const s=getComputedStyle(node);
          return {animation:s.animationName,transition:s.transitionProperty};
        });
        if(!motion.animation.includes('bambodia-media-shadow') || !motion.transition.includes('transform'))
          throw new Error('Desktop media shadow motion not active '+JSON.stringify(motion));
        await page.emulateMedia({reducedMotion:'reduce'});
        const reduced=await preview.evaluate(node=>getComputedStyle(node).animationName);
        if(reduced!=='none') throw new Error('Reduced-motion accessibility not honored');
        await page.emulateMedia({reducedMotion:'no-preference'});
      }
      checks+=4;
      if(!(await page.locator('#overview.premium-content-section').isVisible()) ||
         !(await page.locator('#publisher.premium-side-creator').isVisible()))
        throw new Error(device.name+' '+kind+' missing overview or publisher sidebar');
      if(await page.getByRole('button',{name:/buy now/i}).count())
        throw new Error(device.name+' '+kind+' invented checkout button on payment-disabled platform');
      if(kind==='product'){
        if(!(await page.locator('#license').isVisible()))
          throw new Error(device.name+' product license details absent');
        if(!(await preview.locator('img.premium-showcase-cover').isVisible()))
          throw new Error(device.name+' product approved preview absent');
        const image=await preview.locator('img').evaluate(img=>({loaded:img.complete,w:img.naturalWidth}));
        if(!image.loaded||image.w<=0)
          throw new Error(device.name+' approved product preview failed to load '+JSON.stringify(image));
        if(!(await page.getByText('Direct checkout is not enabled').isVisible()))
          throw new Error(device.name+' product missing truthful checkout restriction');
        if(!(await page.locator('select[data-detail-license-tier]').isVisible()) ||
           !(await page.locator('a[data-detail-license-terms]').isVisible()) ||
           await page.getByRole('button',{name:/buy now/i}).count())
          throw new Error(device.name+' product license selector or checkout safety regression');
        const card=page.locator('.premium-offer-v3');
        if(!(await card.isVisible()) ||
           !(await card.locator('.premium-feature-checklist li').count() >= 3) ||
           !(await card.locator('details.premium-license-scope').isVisible()) ||
           await card.getByText(/free support|future product updates|quality checked by codester/i).count())
          throw new Error(device.name+' product premium benefit list or license scope regression');
        await card.locator('details.premium-license-scope summary').click();
        if(!(await card.locator('[data-detail-license-description]').isVisible()))
          throw new Error(device.name+' product license scope disclosure does not expand');
        const tier=card.locator('select[data-detail-license-tier]');
        const options=await tier.locator('option').count();
        if(options>1){
          await tier.selectOption('extended');
          const selected=await tier.locator('option:checked').getAttribute('data-price');
          if((await card.locator('[data-detail-license-price]').innerText()).trim()!==selected)
            throw new Error(device.name+' license tier price did not update');
        }
        checks+=3;
      }else{
        if(!(await page.locator('#workflow').isVisible()))
          throw new Error(device.name+' '+kind+' missing private inquiry workflow');
        if(!(await page.getByRole('link',{name:/sign in to contact/i}).isVisible()))
          throw new Error(device.name+' '+kind+' missing guest sign-in action');
        if(!(await page.locator('.premium-offer-v3').isVisible()) ||
           await page.locator('.premium-offer-v3 .premium-feature-checklist li').count()<3)
          throw new Error(device.name+' '+kind+' professional checkmark list missing');
      }
      for(const theme of ['light','dark']){
        await page.evaluate(theme=>{document.documentElement.dataset.theme=theme;},theme);
        const dimensions=await page.evaluate(()=>{
          const main=document.querySelector('.premium-detail-main').getBoundingClientRect();
          const sidebar=document.querySelector('.premium-detail-sidebar').getBoundingClientRect();
          return {
            scrollWidth:document.documentElement.scrollWidth,
            viewport:window.innerWidth,
            mainLeft:main.left,mainRight:main.right,
            asideLeft:sidebar.left,asideTop:sidebar.top,mainTop:main.top
          };
        });
        if(dimensions.scrollWidth>dimensions.viewport+5)
          throw new Error(device.name+' '+kind+' '+theme+' horizontal overflow '+JSON.stringify(dimensions));
        if(device.viewport.width>=761 && dimensions.asideLeft<dimensions.mainRight-4)
          throw new Error(device.name+' '+kind+' '+theme+' sidebar overlaps main area '+JSON.stringify(dimensions));
        if(device.viewport.width<=760 && dimensions.asideTop<dimensions.mainTop)
          throw new Error(device.name+' '+kind+' '+theme+' sidebar appears before content');
        checks+=4;
        if(device.name==='desktop')
          await page.screenshot({path:out+'/desktop-'+kind+'-'+theme+'-detail.png',fullPage:true});
      }
      await page.evaluate(()=>{document.documentElement.dataset.theme=localStorage.getItem('bambodia-theme')||'light';});
    }
    checks+=8;

    if(device.name==='desktop'){
      await page.goto(origin+'/register',{waitUntil:'networkidle'});
      const colors=await page.evaluate(()=>({
        primary:getComputedStyle(document.documentElement).getPropertyValue('--accent').trim(),
        secondary:getComputedStyle(document.documentElement).getPropertyValue('--secondary').trim(),
      }));
      if(!['#c2410c','#fb923c'].includes(colors.primary) || !['#1d4ed8','#93c5fd'].includes(colors.secondary))
        throw new Error('Expected orange/blue platform colors: '+JSON.stringify(colors));
      const language=page.locator('.auth-tools .language-menu');
      await language.locator('summary').click();
      const flags=language.locator('.language-options .locale-flag');
      if(await flags.count()!==8)
        throw new Error('Expected 8 supported locale SVG flags');
      await language.locator('button[name="locale"][value="km"]').click();
      await page.waitForLoadState('networkidle');
      if(await page.locator('html').getAttribute('lang')!=='km' ||
         !(await language.locator('summary').getAttribute('aria-label')).endsWith('ខ្មែរ'))
        throw new Error('Locale POST did not persist selected Khmer locale');
      const authTheme=await page.locator('html').getAttribute('data-theme');
      await page.locator('.auth-tools [data-theme-toggle]').click();
      if(await page.locator('html').getAttribute('data-theme')!==(authTheme==='dark'?'light':'dark'))
        throw new Error('Theme did not toggle');
      checks+=4;
      await page.goto(origin+'/login',{waitUntil:'networkidle'});
      await page.locator('input[name="email"]').fill('browser.client@example.test');
      await page.locator('input[name="password"]').fill('BrowserOnlyPassword123!');
      await page.locator('form.auth-form button[type="submit"]').click();
      await page.waitForURL(/\/account\?/,{timeout:15000});
      await page.goto(origin+'/en',{waitUntil:'networkidle'});
      const profileMenu=page.locator('.site-header .profile-dropdown');
      await profileMenu.locator('summary').click();
      if(!(await profileMenu.locator('.profile-theme-row [data-theme-toggle]').isVisible()))
        throw new Error('Theme control is not the last profile tray action');
      const beforeTheme=await page.locator('html').getAttribute('data-theme');
      await profileMenu.locator('[data-theme-toggle]').click();
      if(beforeTheme===await page.locator('html').getAttribute('data-theme'))
        throw new Error('Profile-menu theme action did not toggle');
      checks+=2;
      await page.goto(origin+'/search',{waitUntil:'networkidle'});
      const saveCard=page.locator('article.marketplace-card').filter({hasText:'Browser QA Published Service'}).first();
      const save=saveCard.locator('.marketplace-card-save button.save-star');
      const overlay=saveCard.locator('.marketplace-card-save');
      if(await save.locator('xpath=ancestor::a').count())
        throw new Error('Save star must not be nested inside another link');
      await page.mouse.move(4,4);
      if(await overlay.evaluate(element=>getComputedStyle(element).opacity)!=='0')
        throw new Error('Card save star must be hidden at rest on a desktop');
      await saveCard.hover();
      if(await overlay.evaluate(element=>getComputedStyle(element).opacity)!=='1')
        throw new Error('Card save star must show on hover');
      const hasTransparentSaveStar=button=>{
        const style=getComputedStyle(button);
        return style.backgroundColor==='rgba(0, 0, 0, 0)' &&
          style.borderColor==='rgba(0, 0, 0, 0)' && style.boxShadow==='none' &&
          style.width==='44px' && style.height==='44px';
      };
      if(!(await save.evaluate(hasTransparentSaveStar)))
        throw new Error('Card save star background should be transparent with the original hit area');
      await page.mouse.move(4,4);
      await saveCard.locator('.marketplace-card-art').focus();
      await page.keyboard.press('Tab');
      if(!(await save.evaluate(button=>document.activeElement===button)) ||
         await overlay.evaluate(element=>getComputedStyle(element).opacity)!=='1')
        throw new Error('Card save star must show on keyboard focus');
      await page.keyboard.press('Enter');
      await save.locator('xpath=..').locator('input[name="_method"][value="DELETE"]').waitFor({state:'attached'});
      if(await save.getAttribute('aria-pressed')!=='true')
        throw new Error('Saving must render the pressed star state');
      if(!(await save.evaluate(hasTransparentSaveStar)))
        throw new Error('The saved star should also have a transparent background');
      await page.goto(origin+'/account/saved-listings',{waitUntil:'networkidle'});
      await page.getByRole('link',{name:'Browser QA Published Service',exact:true}).click();
      await page.waitForURL(/\/service\?=\d{9}-browser-qa-published-service$/);
      if(!(await page.getByRole('heading',{name:'Browser QA Published Service',exact:true}).isVisible()))
        throw new Error('Saved listing title did not open the matching public listing');
      await page.goto(origin+'/search',{waitUntil:'networkidle'});
      await saveCard.hover();
      await save.click();
      await save.locator('xpath=..').locator('input[name="_method"]').waitFor({state:'detached'});
      if(await save.getAttribute('aria-pressed')!=='false')
        throw new Error('Removing a saved listing must reset the star');
      checks+=8;

      // The Account shell must keep its sidebar and content scroll independent.
      await page.goto(origin+'/en/account/notifications?filter=read',{waitUntil:'networkidle'});
      if(!(await page.locator('#account-notification-event').isVisible()))
        throw new Error('Account notification event filter is missing');
      if(!(await page.getByText('Read notifications').first().isVisible()))
        throw new Error('Account read-state notification filter failed');
      await page.goto(origin+'/en/contracts?status=active',{waitUntil:'networkidle'});
      if(!(await page.locator('select[name="status"] option[value="active"]:checked').count()))
        throw new Error('Private contract status filter is missing');
      checks+=3;
      await page.goto(origin+'/en/account',{waitUntil:'networkidle'});
      if(!(await page.getByRole('heading',{name:'Agreements needing attention'}).isVisible()))
        throw new Error('Account operational agreements section missing');
      const accountOverview=page.locator('.customer-account-overview');
      if(!(await accountOverview.locator('a.workspace-overview-metric').first().isVisible()))
        throw new Error('Account personal activity cards missing');
      // Measure actual CSS layout with role-sized card counts and independently sized content areas.
      const balanceErrors=await accountOverview.evaluate(root=>{
        const original=root.querySelector('.workspace-overview-grid');
        const seed=[...original.children];
        const errors=[];
        const measure=(grid,width,expectedColumns,count)=>{
          const cards=[...grid.children];
          const rows=[];
          for(const card of cards){
            const row=rows.find(r=>r.top===card.offsetTop);
            if(row)row.cards.push(card);else rows.push({top:card.offsetTop,cards:[card]});
          }
          for(const row of rows){
            const first=row.cards[0],last=row.cards.at(-1);
            const left=first.offsetLeft,right=last.offsetLeft+last.offsetWidth;
            if(Math.abs(left)>2 || Math.abs(right-grid.clientWidth)>2)
              errors.push({width,count,reason:'incomplete row',left,right,gridWidth:grid.clientWidth});
            if(expectedColumns>=3 && count>=4 && row.cards.length===1)
              errors.push({width,count,reason:'orphan card'});
            if(row.cards.length>expectedColumns)
              errors.push({width,count,reason:'too many columns'});
            if(row.cards.some(card=>Math.abs(card.offsetWidth-first.offsetWidth)>2))
              errors.push({width,count,reason:'unequal card widths'});
            if(row.cards.some(card=>card.scrollWidth>card.clientWidth+2))
              errors.push({width,count,reason:'card text overflow'});
          }
          if(rows.reduce((sum,row)=>sum+row.cards.length,0)!==count)
            errors.push({width,count,reason:'card count changed'});
          return rows.map(row=>row.cards.length);
        };
        for(const [width,columns] of [[300,1],[360,2],[640,3],[900,4],[1160,4]]){
          const shell=document.createElement('div');
          shell.className='customer-account-overview';
          Object.assign(shell.style,{position:'fixed',top:'0',left:'0',width:width+'px',visibility:'hidden',pointerEvents:'none'});
          const grid=document.createElement('div');
          grid.className='workspace-overview-grid';
          grid.style.position='relative';
          shell.append(grid);
          document.body.append(shell);
          try{
            for(let count=4;count<=10;count++){
              grid.replaceChildren(...Array.from({length:count},(_,i)=>seed[i%seed.length].cloneNode(true)));
              const rowCounts=measure(grid,width,columns,count);
              if(width===900 && count===10 && rowCounts.join(',')!=='4,4,2')
                errors.push({width,count,reason:'expected 4,4,2',rowCounts});
              if(width===640 && count===10 && rowCounts.join(',')!=='3,3,2,2')
                errors.push({width,count,reason:'expected 3,3,2,2',rowCounts});
            }
          }finally{shell.remove();}
        }
        return errors;
      });
      if(balanceErrors.length)throw new Error('Account metric grid balance regression '+JSON.stringify(balanceErrors));

      if(!(await accountOverview.getByRole('heading',{name:'Marketplace activity',exact:true}).isVisible()) ||
         !(await accountOverview.getByRole('heading',{name:'Recent notifications',exact:true}).isVisible()) ||
         !(await accountOverview.getByRole('heading',{name:'Profile details',exact:true}).isVisible()) ||
         !(await accountOverview.getByRole('heading',{name:'Edit profile',exact:true}).isVisible()) ||
         !(await accountOverview.getByRole('heading',{name:'Action center',exact:true}).isVisible()) ||
         !(await accountOverview.locator('.account-action-center').isVisible()) ||
         !(await accountOverview.locator('.account-profile-columns').isVisible()) ||
         await accountOverview.locator('.workspace-quick-actions').count())
        throw new Error('Account overview activity or profile panels missing');
      if(await page.locator('.studio-dashboard, .studio-analytics, link[href*="creator-studio-analytics.css"], script[src*="creator-studio-analytics.js"]').count())
        throw new Error('Account workspace unexpectedly renders creator private operations');
      checks+=4;
      if(await page.locator('body').getAttribute('data-workspace')!=='account')
        throw new Error('Account workspace did not use shared premium shell');
      if(!(await page.locator('.workspace-menu-search input').isVisible()))
        throw new Error('Account header search is missing');
      const accountLanguage=page.locator('.workspace-top-actions > .language-menu');
      if(!(await accountLanguage.locator('summary .locale-flag').isVisible()) ||
         await accountLanguage.locator('summary .language-current').isVisible())
        throw new Error('Account header must display only the selected language flag');
      if(!(await accountLanguage.locator('summary').getAttribute('aria-label'))?.includes('Language:') ||
         await accountLanguage.locator('.language-options form button[name="locale"]').count()!==8)
        throw new Error('Account language dropdown options or accessibility changed');
      const verifyResponsivePerformanceFilters=async(viewer)=>{
        const viewport=viewer.viewportSize();
        const toggle=viewer.locator('[data-performance-filter-toggle]');
        const panel=viewer.locator('#'+await toggle.getAttribute('aria-controls'));
        const heading=toggle.locator('..');
        try{
          for(const width of [1920,1440,1280,1024,768,390]){
            await viewer.setViewportSize({width,height:900});
            await viewer.waitForFunction(()=>{
              const t=document.querySelector('[data-performance-filter-toggle]');
              return t.hidden===(t.parentElement.clientWidth>=1050);
            });
            const centers=viewer.locator('.admin-management-shortcuts');
            if(await viewer.locator('[data-role-dashboard="admin"]').count()){
              if(await centers.count()!==1||await centers.locator('a').count()!==4)
                throw new Error('Missing four management shortcuts');
              const rects=await centers.locator('a').evaluateAll(links=>links.map(link=>{
                const r=link.getBoundingClientRect();
                return {x:r.x,y:r.y,right:r.right,width:r.width,height:r.height,label:link.getAttribute('aria-label'),href:link.href,icon:!!link.querySelector('svg')};
              }));
              const tabs=['customer-growth','automation','marketplace-intelligence','creator-success'];
              if(rects.some((r,i)=>r.width!==44||r.height!==44||r.right>width+2||Math.abs(r.y-rects[0].y)>2||!r.icon||!r.label?.startsWith('Open ')||new URL(r.href).searchParams.get('tab')!==tabs[i]))
                throw new Error('Management shortcuts not compact or correctly linked: '+JSON.stringify(rects));
              if(await viewer.locator('.launch-links').count())
                throw new Error('Old long admin management buttons are still present');
            }else if(await centers.count()){
              throw new Error('Admin management shortcuts leaked into Creator Studio');
            }
            const compact=await toggle.isVisible();
            if(width===1920 && compact || width<=1024 && !compact)
              throw new Error('Incorrect responsive filter mode at '+width);
            if(!compact){
              if(!await panel.isVisible()) throw new Error('Desktop filters hidden');
              continue;
            }
            if(await panel.isVisible()) throw new Error('Compact filters must start closed');
            const title=heading.locator('div').first();
            const [t,h]=await Promise.all([toggle.boundingBox(),title.boundingBox()]);
            if(!t||!h||Math.abs(t.y-h.y)>4||t.x<h.x+h.width-2)
              throw new Error('Filter toggle is not at top right at '+width);
            const before=await heading.boundingBox();
            await toggle.click();
            await panel.waitFor({state:'visible'});
            const after=await heading.boundingBox();
            const bounds=await panel.boundingBox();
            if(!bounds||bounds.x<0||bounds.x+bounds.width>width+2||Math.abs(before.height-after.height)>1)
              throw new Error('Filter popup overflows or shifts layout at '+width);
            if(await panel.locator('a:visible,button:visible').count()!==8)
              throw new Error('Compact filters missing options');
            await viewer.keyboard.press('Escape');
            if(await panel.isVisible()||await toggle.getAttribute('aria-expanded')!=='false' ||
               !await toggle.evaluate(el=>el===document.activeElement))
              throw new Error('Filter Escape/focus behavior failed');
          }
        }finally{await viewer.setViewportSize(viewport);}
      };
      const verifyOverviewFilters=async(viewer,workspace)=>{
        const root=viewer.locator('[data-role-dashboard="'+workspace+'"]');
        if(await root.count()!==1) throw new Error('Missing isolated role overview: '+workspace);
        const trends=root.locator('[data-dashboard-trends]');
        if(await trends.count()!==1 || await trends.locator('.role-dashboard-trend').count()<1)
          throw new Error('Real trend charts missing: '+workspace);
        if(workspace==='admin'){
          const controls=root.locator('[data-admin-performance-filters]');
          if(await controls.locator('[data-admin-filter-type]').count()!==5 || await controls.locator('[data-admin-filter-period]').count()!==3)
            throw new Error('Missing admin type and calendar period controls');
          const initialPath=new URL(viewer.url()).pathname;
          for(const [kind,value,type,period] of [
            ['type','product','product','month'],['period','quarter','product','quarter'],
            ['type','project','project','quarter'],['period','year','project','year'],
            ['type','freelance','freelance','year'],['type','service','service','year'],
            ['type','all','all','year'],['period','month','all','month'],
          ]){
            const toggle=root.locator('[data-performance-filter-toggle]');
            if(await toggle.isVisible()&&!await controls.isVisible()) await toggle.click();
            await controls.locator('[data-admin-filter-'+kind+'="'+value+'"]').click();
            await viewer.waitForURL(url=>url.pathname===initialPath && url.searchParams.get('type')===type && url.searchParams.get('period')===period);
            if(await controls.locator('[data-admin-filter-type="'+type+'"]').getAttribute('aria-current')!=='true' ||
               await controls.locator('[data-admin-filter-period="'+period+'"]').getAttribute('aria-current')!=='true')
              throw new Error('Admin filters did not preserve selected workstream and calendar period');
            if(await root.locator('[data-admin-performance-trends]').count()!==1 || !await controls.locator('[data-admin-report-range]').count())
              throw new Error('Admin reporting range or real charts missing');
          }
          const extent=await controls.evaluate(el=>({width:el.scrollWidth,client:el.clientWidth}));
          if(extent.width>extent.client+5)throw new Error('Admin filter overflow '+JSON.stringify(extent));
        }else{
          if(await root.locator('[data-admin-performance-filters]').count())throw new Error('Admin filters leaked to '+workspace);
          const periods=root.locator('[data-dashboard-period-filter]');
          await periods.waitFor({state:'visible'});
          const n=await trends.locator('.role-dashboard-trend').count();
          await periods.locator('[data-dashboard-period="12"]').click();
          if(await trends.locator('[data-trend-period="12"]:visible').count()!==n || await trends.locator('[data-trend-period="4"]:visible').count()!==0 || await periods.locator('[data-dashboard-period="12"]').getAttribute('aria-pressed')!=='true')
            throw new Error('Dashboard 12-week report switch failed: '+workspace);
          await periods.locator('[data-dashboard-period="4"]').click();
          if(await trends.locator('[data-trend-period="4"]:visible').count()!==n || await trends.locator('[data-trend-period="12"]:visible').count()!==0)
            throw new Error('Dashboard 4-week report switch failed: '+workspace);
        }
        const tables=root.locator('[data-dashboard-table]');
        if(await tables.count()<1) throw new Error('Missing dashboard record tables: '+workspace);
        for(const table of await tables.all()){
          const search=table.locator('[data-dashboard-search]');
          await search.waitFor({state:'visible'});
          const original=await table.locator('[data-dashboard-row]').count();
          await search.fill('no-record-should-match-9b2137c6');
          if(await table.locator('[data-dashboard-row]:visible').count()!==0 || !(await table.locator('[data-dashboard-empty]').isVisible()))
            throw new Error('Overview search did not filter records: '+workspace);
          await table.locator('[data-dashboard-reset]').click();
          if(await table.locator('[data-dashboard-row]:visible').count()!==original || await search.inputValue()!=='')
            throw new Error('Overview filter reset did not restore records: '+workspace);
          const status=table.locator('[data-dashboard-status]');
          if(await status.count()){
            const value=await status.locator('option').nth(1).getAttribute('value');
            await status.selectOption(value);
            const mismatch=await table.locator('[data-dashboard-row]:visible').evaluateAll((nodes,value)=>nodes.some(row=>row.dataset.status!==value),value);
            if(mismatch)throw new Error('Overview status filter returned wrong records: '+workspace);
            await table.locator('[data-dashboard-reset]').click();
          }
        }
      };
      await verifyOverviewFilters(page,'account');
      if(!(await accountOverview.evaluate(root=>!!(root.querySelector('[aria-labelledby="customer-activity-heading"]').compareDocumentPosition(root.querySelector('.workspace-overview-grid'))&Node.DOCUMENT_POSITION_FOLLOWING))))
        throw new Error('My Account does not start with marketplace activity');
      const verifyGlassSidebar=async (viewer,workspace)=>{
        const sidebar=viewer.locator('#workspace-sidebar');
        const edge=viewer.locator('[data-workspace-glass-toggle]');
        const primary=viewer.locator('[data-workspace-toggle]');
        const viewport=viewer.viewportSize();
        const originalTheme=await viewer.evaluate(()=>document.documentElement.dataset.theme);
        const originalCollapsed=await viewer.locator('body.workspace-collapsed').count();
        if(await viewer.locator('body').getAttribute('data-workspace')!==workspace)
          throw new Error('Unexpected workspace for glass sidebar test: '+workspace);
        const entries=await sidebar.locator('a.workspace-nav-link').evaluateAll(nodes=>nodes.map(n=>[n.href,n.title]));
        if(!entries.length || await sidebar.locator('.workspace-sidebar-identity, .profile-avatar').count())
          throw new Error('Glass sidebar lost navigation or retained duplicate profile');
        if(await viewer.locator('.workspace-topbar [data-workspace-toggle]').count() || await primary.isVisible())
          throw new Error('Desktop header still has sidebar toggle');
        if(await viewer.locator('.workspace-topbar .workspace-top-title').count())
          throw new Error('Duplicated workspace title remains in header');
        if(!(await viewer.locator('.workspace-menu-search input').isVisible()) || !(await sidebar.locator('.workspace-kind').count()))
          throw new Error('Workspace search or sidebar workspace name missing');
        try {
          if(originalCollapsed) await edge.click();
          for(const theme of ['light','dark']){
            await viewer.evaluate(theme=>document.documentElement.dataset.theme=theme,theme);
            await edge.waitFor({state:'visible'});
            const expanded=await sidebar.evaluate(el=>({width:el.getBoundingClientRect().width,radius:parseFloat(getComputedStyle(el).borderRadius),background:getComputedStyle(el).backgroundColor,blur:getComputedStyle(el).backdropFilter,reflection:getComputedStyle(el).backgroundImage,underlay:getComputedStyle(el.parentElement).backgroundImage}));
            if(expanded.width<200 || expanded.radius<15 || expanded.background==='rgba(0, 0, 0, 0)' || !expanded.blur.includes('blur(') || expanded.reflection==='none' || expanded.underlay==='none')
              throw new Error('Glass expanded sidebar geometry: '+JSON.stringify({workspace,theme,expanded}));
            const canvas=await viewer.evaluate(()=>{
              const shell=document.querySelector('#workspace-shell'),main=document.querySelector('#workspace-main');
              const probe=document.createElement('span');
              probe.style.backgroundColor='var(--bg)';
              shell.append(probe);
              const themeColor=getComputedStyle(probe).backgroundColor;
              probe.remove();
              const header=document.querySelector('.workspace-topbar'),search=header.querySelector('.workspace-menu-search');
              return {
                canvas:getComputedStyle(shell).backgroundColor,
                main:getComputedStyle(main).backgroundColor,
                themeColor,
                searchFirst:header.firstElementChild===search,
                searchWidth:search.getBoundingClientRect().width,
                overflow:header.scrollWidth>header.clientWidth+2
              };
            });
            if(canvas.canvas!==canvas.themeColor || canvas.main!=='rgba(0, 0, 0, 0)' || !canvas.searchFirst || canvas.searchWidth<150 || canvas.overflow)
              throw new Error('Shared premium canvas or simplified header failed: '+JSON.stringify({workspace,theme,canvas}));
            const glass=await viewer.evaluate(()=>{
              const header=document.querySelector('.workspace-top-actions');
              const utilitySelectors=[':scope > .workspace-home-link',':scope > .workspace-notifications > summary',':scope > [data-theme-toggle]',':scope > .language-menu.header-flag-only > .language-trigger'];
              const utilities=utilitySelectors.map(selector=>{
                const el=header.querySelector(selector);
                if(!el)return {selector,missing:true};
                const style=getComputedStyle(el),rect=el.getBoundingClientRect();
                return {selector,background:style.backgroundColor,image:style.backgroundImage,border:style.borderTopColor,shadow:style.boxShadow,width:rect.width,height:rect.height};
              });
              const cards=[...document.querySelectorAll('#workspace-content .workspace-overview-metric,#workspace-content .metric,#workspace-content .account-metric,#workspace-content .account-overview-chart,#workspace-content .panel:not(.issued-token)')].filter(el=>el.getClientRects().length);
              const describe=el=>{
                const style=getComputedStyle(el);
                return {className:el.className,background:style.backgroundColor,reflection:style.backgroundImage,shadow:style.boxShadow,blur:style.backdropFilter};
              };
              return {utilities,cards:cards.map(describe),metricCount:cards.filter(el=>el.matches('.workspace-overview-metric,.metric,.account-metric')).length,chartCount:cards.filter(el=>el.matches('.account-overview-chart')).length,flag:!!header.querySelector('.language-trigger .locale-flag'),profile:!!header.querySelector('.workspace-profile')};
            });
            if(glass.utilities.some(u=>u.missing||u.background!=='rgba(0, 0, 0, 0)'||u.image!=='none'||u.border!=='rgba(0, 0, 0, 0)'||u.shadow!=='none'||u.width<34||u.height<34)||!glass.flag||!glass.profile)
              throw new Error('Unboxed header utility acceptance failed: '+JSON.stringify({workspace,theme,utilities:glass.utilities}));
            const expected=theme==='dark'?'rgba(17, 32, 54, 0.64)':'rgba(255, 255, 255, 0.6)';
            if((!glass.metricCount && workspace!=='developer') || (workspace==='account' && glass.chartCount<1) || glass.cards.some(card=>card.background!==expected||card.reflection==='none'||card.shadow==='none'))
              throw new Error('Workspace glass card acceptance failed: '+JSON.stringify({workspace,theme,glass}));
            if(glass.cards.filter(card=>typeof card.className==='string'&&/\b(workspace-overview-metric|account-overview-chart)\b/.test(card.className)).some(card=>!card.blur.includes('blur(')))
              throw new Error('Display-card backdrop blur missing: '+workspace+'/'+theme);
            await viewer.screenshot({path:out+'/glass-v4-'+workspace+'-'+theme+'-expanded.png',fullPage:false});
            if(await edge.getAttribute('aria-expanded')!=='true') throw new Error('Expanded glass toggle ARIA state incorrect');
            await edge.click();
            await viewer.waitForFunction(()=>document.body.classList.contains('workspace-collapsed') && document.querySelector('#workspace-sidebar').getBoundingClientRect().width<95);
            if(await edge.getAttribute('aria-expanded')!=='false' || await primary.getAttribute('aria-expanded')!=='false')
              throw new Error('Glass and header controls out of sync');
            if(await sidebar.locator('.workspace-nav-text:visible').count() || await sidebar.locator('.workspace-brand-pair').isVisible())
              throw new Error('Collapsed sidebar did not become icon-only');
            const favicon=sidebar.locator('.workspace-favicon-pair img.brand-logo-'+theme);
            if(!(await favicon.isVisible()) || await sidebar.locator('.workspace-favicon-pair img:visible').count()!==1)
              throw new Error('Theme-specific favicon missing in collapsed sidebar');
            const faviconSource=await favicon.getAttribute('src');
            const themeFavicon=await viewer.locator('link[data-site-theme-icon]').getAttribute('data-'+theme+'-href');
            if(faviconSource!==themeFavicon) throw new Error('Collapsed sidebar does not use actual site favicon');
            if(workspace==='admin') await viewer.screenshot({path:out+'/unified-glass-'+theme+'-collapsed.png',fullPage:false});
            const collapsedEntries=await sidebar.locator('a.workspace-nav-link').evaluateAll(nodes=>nodes.map(n=>[n.href,n.title]));
            if(JSON.stringify(entries)!==JSON.stringify(collapsedEntries))
              throw new Error('Sidebar collapse changed role-governed links');
            await edge.click();
            await viewer.waitForFunction(()=>!document.body.classList.contains('workspace-collapsed') && document.querySelector('#workspace-sidebar').getBoundingClientRect().width>200);
          }
          await viewer.setViewportSize({width:390,height:844});
          // Resize resolves before matchMedia listeners necessarily finish synchronizing.
          await viewer.waitForFunction(()=>{
            const edge=document.querySelector('[data-workspace-glass-toggle]');
            const primary=document.querySelector('[data-workspace-toggle]');
            return matchMedia('(max-width:850px)').matches &&
              !document.body.classList.contains('workspace-collapsed') &&
              !document.body.classList.contains('workspace-mobile-open') &&
              getComputedStyle(edge).display==='none' &&
              primary.getAttribute('aria-expanded')==='false' &&
              edge.getAttribute('aria-expanded')==='false';
          });
          if(await edge.isVisible() || !(await primary.isVisible()) || await primary.getAttribute('aria-expanded')!=='false') throw new Error('Closed mobile drawer state incorrect');
          await primary.click();
          await edge.waitFor({state:'visible'});
          if(await edge.getAttribute('aria-expanded')!=='true' || !(await sidebar.locator('.workspace-nav-text').first().isVisible()))
            throw new Error('Mobile drawer did not reveal role-governed navigation');
          await edge.click();
          await edge.waitFor({state:'hidden'});
          if(await primary.getAttribute('aria-expanded')!=='false') throw new Error('Mobile drawer failed to close');
          await primary.click();
          await viewer.keyboard.press('Escape');
          await edge.waitFor({state:'hidden'});
        } finally {
          await viewer.setViewportSize(viewport);
          await viewer.waitForFunction(()=>!document.body.classList.contains('workspace-mobile-open'));
          const current=await viewer.locator('body.workspace-collapsed').count();
          if(current!==originalCollapsed) await edge.click();
          await viewer.evaluate(theme=>document.documentElement.dataset.theme=theme,originalTheme);
        }
      };
      await verifyGlassSidebar(page,'account');
      await page.locator('[data-workspace-glass-toggle]').click();
      if(!(await page.locator('body.workspace-collapsed').count()))
        throw new Error('Desktop sidebar did not collapse to icons');
      await page.goto(origin+'/en/account/saved-jobs',{waitUntil:'networkidle'});
      if(!(await page.locator('body.workspace-collapsed').count()))
        throw new Error('Sidebar collapse preference was not persisted between pages');
      // Expand labels before checking visibility of matching menu text.
      await page.locator('[data-workspace-glass-toggle]').click();
      await page.locator('[data-workspace-search]').fill('Notifications');
      if(!(await page.locator('.workspace-nav-link:visible').getByText('Notifications').isVisible()))
        throw new Error('Workspace navigation search not functional');
      await page.locator('[data-workspace-search]').fill('');
      checks+=5;

      // Admin and Developer have separate role-governed menus, not account clones.
      const adminContext=await browser.newContext({viewport:device.viewport});
      const admin=await adminContext.newPage();
      await admin.goto(origin+'/en/login',{waitUntil:'networkidle'});
      await admin.locator('input[name="email"]').fill('browser.admin@example.test');
      await admin.locator('input[name="password"]').fill('BrowserOnlyPassword123!');
      await admin.locator('form.auth-form button[type="submit"]').click();
      await admin.waitForURL(/\/dashboard/,{timeout:15000});
      await admin.goto(origin+'/en/dashboard',{waitUntil:'networkidle'});
      const adminHeader=await admin.locator('.workspace-topbar').evaluate(el=>({
        height:el.getBoundingClientRect().height,
        logos:document.querySelectorAll('.workspace-brand-pair img').length
      }));
      if(adminHeader.height>64 || adminHeader.logos!==2)
        throw new Error('Admin workspace header is not compact or has missing theme logos '+JSON.stringify(adminHeader));
      if(!(await admin.getByRole('heading',{name:'Queues requiring attention'}).isVisible()))
        throw new Error('Admin operational queues missing');
      if(!(await admin.locator('.role-dashboard-kpi[href*="user-manager"]').count()))
        throw new Error('Super-admin account metrics do not lead to User Manager');
      if(!(await admin.getByText('Latest pending marketplace submissions').isVisible()))
        throw new Error('Pending moderation overview missing');
      checks+=3;
      if(await admin.locator('body').getAttribute('data-workspace')!=='admin')
        throw new Error('Admin shell missing');
      await verifyOverviewFilters(admin,'admin');
      await verifyResponsivePerformanceFilters(admin);
      if(await admin.locator('[data-role-dashboard="admin"] .role-dashboard-chart').count()<5||await admin.locator('[data-role-dashboard="admin"] .role-dashboard-kpi').count()!==4||await admin.locator('[data-role-dashboard="admin"] .role-dashboard-shortcut').count()!==0)
        throw new Error('Administration reports or authorized management shortcuts missing');
      await verifyGlassSidebar(admin,'admin');
      const sidebar=admin.locator('#workspace-sidebar');
      const main=admin.locator('#workspace-main');
      const scrollBefore=await main.evaluate(node=>node.scrollTop);
      await sidebar.evaluate(node=>node.scrollTo({top:node.scrollHeight,behavior:'instant'}));
      await admin.waitForTimeout(200);
      const scrollAfter=await main.evaluate(node=>node.scrollTop);
      if(scrollBefore!==scrollAfter)
        throw new Error('Scrolling admin sidebar moved main content');
      if(!(await admin.getByText('Feature Manager').first().count()))
        throw new Error('Admin menu lacks real controls');
      await admin.screenshot({path:out+'/desktop-admin-workspace.png',fullPage:false});
      const profileLink=admin.locator('#workspace-navigation a[title="My Profile"]');
      if(await profileLink.count()!==1 || !/\/dashboard\/profile$/.test(await profileLink.getAttribute('href')))
        throw new Error('Admin My Profile does not target administration');
      // Use the real menu href (including any current language prefix).
      await admin.goto(new URL(await profileLink.getAttribute('href'),origin).href,{waitUntil:'networkidle'});
      if(await admin.locator('body').getAttribute('data-workspace')!=='admin' ||
         await admin.locator('#workspace-navigation a[title="My Profile"]').getAttribute('aria-current')!=='page' ||
         !await admin.getByRole('heading',{name:'My Profile',exact:true}).isVisible() ||
         !/\/dashboard\/profile$/.test(await admin.locator('[data-profile-identity-form]').getAttribute('action')))
        throw new Error('Administration profile editor left admin workspace');
      const profileFields=await admin.locator('[data-profile-identity-form]').evaluate(el=>{
        const s=getComputedStyle(el.querySelector('input[name="name"]'));
        return {width:el.getBoundingClientRect().width,border:s.borderTopStyle};
      });
      if(profileFields.width<=0 || profileFields.border==='none')throw new Error('Administration profile stylesheet not active');
      checks+=3;
      await admin.goto(origin+'/en/dashboard/player-settings',{waitUntil:'domcontentloaded'});
      const typeSelect=admin.getByLabel('Player Type');
      const bamboSettings=admin.locator('[data-player-profile="bambo"]');
      const plyrSettings=admin.locator('[data-player-profile="plyr"]');
      if (await typeSelect.inputValue()!=='bambo' || !(await bamboSettings.isVisible()) || await plyrSettings.isVisible())
        throw new Error('Default player settings did not open on Bambo Player');
      await typeSelect.selectOption('plyr');
      if (await bamboSettings.isVisible() || !(await plyrSettings.getByLabel('Fast-forward').isVisible()))
        throw new Error('Selecting Plyr did not switch to its own controls');
      await plyrSettings.getByLabel('Player Skin').selectOption('ocean');
      await plyrSettings.getByLabel('Overlay text').fill('Browser preview');
      await plyrSettings.getByLabel('Show an ad before public uploaded videos').check();
      await plyrSettings.getByLabel('Ad provider').selectOption('facebook');
      await plyrSettings.getByLabel('Creative format').selectOption('text');
      await plyrSettings.getByLabel('Ad text').fill('Browser test sponsor');
      await admin.getByRole('button',{name:'Save player settings'}).click();
      const savedPreview=admin.locator('.player-settings-preview [data-configured-player="plyr"]');
      await savedPreview.locator('.plyr--full-ui .plyr__controls [data-plyr="play"]').waitFor({state:'visible'});
      if (await savedPreview.locator('[data-player-ad]').count() || !(await savedPreview.getByText('Browser preview').isVisible()))
        throw new Error('The private Plyr preview lost branding or loaded a public ad');
      await admin.screenshot({path:out+'/desktop-player-settings.png',fullPage:false});

      const previewVideoUrl=await savedPreview.locator('video').getAttribute('src');
      const failurePreview=await adminContext.newPage();
      let firstLoadUnavailable=true;
      await failurePreview.route(previewVideoUrl, route => firstLoadUnavailable
        ? route.fulfill({status:503,body:'Temporary test response'})
        : route.continue());
      await failurePreview.goto(origin+'/en/dashboard/player-settings',{waitUntil:'domcontentloaded'});
      const retryButton=failurePreview.getByRole('button',{name:'Retry video'});
      await retryButton.waitFor({state:'visible'});
      firstLoadUnavailable=false;
      await retryButton.click();
      await failurePreview.waitForFunction(() => {
        const video=document.querySelector('.player-settings-preview video[data-plyr-video]');
        return video && !video.error && video.currentTime>0;
      });
      await failurePreview.close();
      checks+=2;


      const sponsored=await adminContext.newPage();
      await sponsored.goto(origin+'/',{waitUntil:'domcontentloaded'});
      await sponsored.locator('.home-blog-card').filter({hasText:'Browser QA Blog Article 03'})
        .first().locator('a.blog-card-media').click();
      const publicPlayer=sponsored.locator('.blog-video-cover [data-configured-player="plyr"]');
      await publicPlayer.locator('.plyr--full-ui .plyr__controls [data-plyr="play"]').waitFor({state:'visible'});
      await publicPlayer.locator('[data-ad-play]').click();
      if (!(await publicPlayer.getByText('Browser test sponsor').isVisible()))
        throw new Error('Public Plyr did not render the configured text pre-roll');
      await publicPlayer.getByRole('button',{name:'Continue to video'}).click();
      await sponsored.waitForFunction(() => {
        const content=document.querySelector('.blog-video-cover video[data-plyr-video]');
        return content && content.currentTime>0;
      });
      await sponsored.close();
      await typeSelect.selectOption('bambo');
      await admin.getByRole('button',{name:'Save player settings'}).click();
      await admin.locator('.player-settings-preview [data-configured-player="bambo"]').waitFor({state:'visible'});
      checks+=7;

      // License Manager: a top-level manual-issuance popup, not an expanded row
      // inside the horizontally scrollable ten-column issued-license table.
      await admin.goto(origin+'/en/dashboard/license-manager',{waitUntil:'networkidle'});
      const issueTrigger=admin.locator('[data-modal-open="license-issue-dialog"]');
      if(!(await issueTrigger.isVisible())) throw new Error('Manual License header action missing');
      const licenseHeaders=await admin.locator('.license-issued-table thead th').allTextContents();
      if(licenseHeaders.map(x=>x.trim()).join('|')!=='No|License|Product|Customer|Terms|Period|Support|Status|Domain|Action')
        throw new Error('Issued License Manager columns have changed: '+licenseHeaders.join(', '));
      const tableWidth=await admin.locator('.license-issued-scroll').evaluate(el=>({viewport:el.clientWidth,table:el.scrollWidth}));
      if(tableWidth.table<=tableWidth.viewport)
        throw new Error('Issued licenses table does not support horizontal scrolling');
      // Both legal starter definitions are draft-only and differentiated by type.
      const regularPreset=admin.locator('[data-license-preset="regular"]');
      await regularPreset.click();
      const definitionDialog=admin.locator('#license-create');
      if(!(await definitionDialog.isVisible()) || await definitionDialog.locator('#license-new-tier').inputValue()!=='regular')
        throw new Error('Regular License draft preset did not populate');
      if(await definitionDialog.locator('#license-new-status').inputValue()!=='draft')
        throw new Error('Regular License preset should not publish without review');
      await definitionDialog.locator('[data-modal-close]').click();
      await admin.locator('[data-license-preset="extended"]').click();
      if(await definitionDialog.locator('#license-new-tier').inputValue()!=='extended')
        throw new Error('Extended License draft preset did not populate');
      await definitionDialog.locator('[data-modal-close]').click();
      checks+=2;
      await issueTrigger.click();
      const issuanceDialog=admin.locator('#license-issue-dialog');
      if(!(await issuanceDialog.isVisible()) || !(await issuanceDialog.evaluate(el=>el.open)))
        throw new Error('Manual License modal is not functional');
      if(await issuanceDialog.locator('select[name="support_term"]').inputValue()!=='six_months')
        throw new Error('Default complimentary product support must be six months');
      await issuanceDialog.locator('[data-modal-close]').first().click();
      if(await issuanceDialog.isVisible()) throw new Error('Manual License modal failed to close');
      await admin.locator('#issued-license-search').fill('nonexistent-license-qa');
      await admin.locator('.license-issued-search button[type="submit"]').click();
      await admin.waitForLoadState('networkidle');
      if(!(await admin.getByText('No issued licenses match your search.').isVisible()))
        throw new Error('Issued License Manager search did not filter results');
      checks+=6;
      await admin.goto(origin+'/en/dashboard/review-queue?type=service',{waitUntil:'networkidle'});
      if(!(await admin.locator('[aria-label="Pending submissions by type"] a[aria-current="page"]').count()))
        throw new Error('Admin moderation type filter is missing');
      if(!(await admin.getByText('Recent moderation audit').isVisible()))
        throw new Error('Admin moderation audit history missing');
      await admin.goto(origin+'/en/dashboard/support-center?status=open',{waitUntil:'networkidle'});
      if(!(await admin.locator('input[aria-label="Search support tickets"]').isVisible()))
        throw new Error('Support triage search missing');
      checks+=3;
      await admin.goto(origin+'/en/developer',{waitUntil:'networkidle'});
      if(!(await admin.locator('[aria-label="Your API credential health"]').count()))
        throw new Error('Developer token-health overview missing');
      if(await admin.locator('.workspace-token-filters a').count()!==5)
        throw new Error('Developer token filters missing');
      await admin.locator('.workspace-token-filters a[href*="status=active"]').click();
      await admin.waitForLoadState('networkidle');
      if(!admin.url().includes('status=active'))
        throw new Error('Developer active-token filter did not navigate');
      checks+=3;
      if(await admin.locator('body').getAttribute('data-workspace')!=='developer')
        throw new Error('Developer workspace is not distinct');
      await verifyOverviewFilters(admin,'developer');
      if(await admin.locator('[data-role-dashboard="developer"] .role-dashboard-chart').count()!==4||await admin.locator('[data-role-dashboard="developer"] .role-dashboard-kpi').count()!==4||await admin.locator('[data-role-dashboard="developer"] a[href$="/developer/docs"]').count()!==1)
        throw new Error('Developer credential lifecycle reports missing');
      await verifyGlassSidebar(admin,'developer');
      if(await admin.locator('.workspace-nav-link').getByText('Digital File Vault').count())
        throw new Error('Developer navigation leaked administration modules');

      // Builder Studio is a public-layout editor, not a private workspace shell.
      await admin.goto(origin+'/en/builder',{waitUntil:'networkidle'});
      if(!(await admin.locator('.site-header').isVisible()) || !(await admin.locator('.site-footer').count()))
        throw new Error('Builder Studio is missing the public Bambodia header and footer');
      if(await admin.locator('#workspace-shell').count())
        throw new Error('Builder Studio must not render inside the Creator/Account workspace');
      if(await admin.locator('.studio-choice').count()!==5)
        throw new Error('Builder Studio did not show all five creator/admin content types');
      if(!(await admin.locator('.studio-landing-hero').isVisible()))
        throw new Error('Builder Studio landing Trust-shield hero is missing');
      if(await admin.locator('.studio-breadcrumb').count())
        throw new Error('Builder Studio landing still shows the breadcrumb');
      if(!(await admin.locator('.studio-landing-website svg').isVisible()))
        throw new Error('Builder Studio Website link is not in the type tabs with an SVG icon');
      if(!(await admin.getByRole('heading',{name:'Regular License'}).isVisible())
        || !(await admin.getByRole('heading',{name:'Extended License'}).isVisible()))
        throw new Error('Builder Studio license guidance missing');
      const actions=admin.locator('.studio-choice-link');
      if(await actions.count()!==5 || await actions.locator('svg').count()!==0)
        throw new Error('Builder Studio choice links must have labels without trailing arrow icons');
      checks+=8;
      for(const kind of ['product','project','service','freelance','job']){
        const response=await admin.goto(origin+'/en/builder?type='+kind,{waitUntil:'networkidle'});
        if(response?.status()!==200)
          throw new Error('Builder Studio '+kind+' page failed with '+response?.status());
        if(!(await admin.locator('.studio-editor-toolbar').isVisible()))
          throw new Error('Builder Studio '+kind+' rich-text toolbar failed to initialize');
        if(!(await admin.locator('input#studio-title').isVisible()))
          throw new Error('Builder Studio '+kind+' has no title input');
        if(!(await admin.locator('[data-featured-preview]').isVisible()))
          throw new Error('Builder Studio '+kind+' missing featured media preview');
        if(await admin.locator('.studio-breadcrumb').count())
          throw new Error('Builder Studio '+kind+' still has a breadcrumb');
        if(!(await admin.locator('.studio-editor-hero .studio-landing-shield').isVisible()))
          throw new Error('Builder Studio '+kind+' is missing the centered Trust Shield hero');
        if(!(await admin.locator('#studio-terms-popup').count()) || !(await admin.locator('[data-builder-terms-check]').count()))
          throw new Error('Builder Studio '+kind+' terms confirmation is missing');
        if(await admin.getByText('Headings · Lists · Links · Tables · Formatting').count())
          throw new Error('Builder Studio editor still shows redundant formatting text');
        if(!(await admin.getByRole('heading',{name:'Builder Studio',exact:true}).isVisible()))
          throw new Error('Builder Studio '+kind+' centered heading is missing');
        if(!(await admin.locator('.studio-type-actions [data-builder-preview-toggle]').isVisible())
          || !(await admin.locator('.studio-type-actions').getByRole('link',{name:'My Content'}).isVisible())
          || !(await admin.locator('.studio-type-actions').getByRole('link',{name:'Website'}).isVisible())
          || !(await admin.locator('.studio-type-actions a svg').last().isVisible()))
          throw new Error('Builder Studio '+kind+' tools are not in the right-side type tabs');
        checks+=7;
      }
      await admin.goto(origin+'/en/builder?type=product',{waitUntil:'networkidle'});
      if(!(await admin.locator('#studio-regular-price').isVisible())
        || !(await admin.locator('#studio-extended-price').isVisible())
        || !(await admin.locator('#studio-original-title').isVisible())
        || !(await admin.locator('[data-gallery-grid]').isVisible()))
        throw new Error('Product license pricing, screenshot gallery or original upload instructions missing');
      await admin.locator('[data-builder-terms-check]').click();
      if(!(await admin.locator('#studio-terms-popup').isVisible()))
        throw new Error('Clicking the terms checkbox did not open the professional terms dialog');
      const popup=await admin.locator('#studio-terms-popup').boundingBox();
      const viewportSize=admin.viewportSize();
      if(!popup || Math.abs(popup.x+popup.width/2-viewportSize.width/2)>32
        || Math.abs(popup.y+popup.height/2-viewportSize.height/2)>32)
        throw new Error('Builder Studio Terms dialog is not centered: '+JSON.stringify({popup,viewportSize}));
      await admin.locator('[data-builder-terms-accept]').click();
      if(!(await admin.locator('[data-builder-terms-check]').isChecked()))
        throw new Error('Accepting terms failed to check the required consent control');
      checks+=4;
      if(!(await admin.locator('input#studio-software-version').isVisible())
        || !(await admin.locator('input#studio-software-published').isVisible())
        || !(await admin.locator('input#studio-software-updated').isVisible()))
        throw new Error('Product release version and date metadata missing from Basic Information');
      if(!(await admin.locator('[data-editor-resize-handle]').isVisible()))
        throw new Error('Lower-left editor resize grip missing');
      const grip=admin.locator('[data-editor-resize-handle]');
      const originalEditorHeight=await admin.locator('[data-editor-surface]').evaluate(el=>el.getBoundingClientRect().height);
      await grip.focus();
      await grip.press('ArrowDown');
      const resizedEditorHeight=await admin.locator('[data-editor-surface]').evaluate(el=>el.getBoundingClientRect().height);
      if(resizedEditorHeight<=originalEditorHeight)
        throw new Error('Keyboard resize did not expand rich-text editor');
      checks+=2;
      const editable=admin.locator('[data-editor-surface]');
      await editable.fill('A professionally documented original product with accessible designs, licensing information and maintained deliverables.');
      if(!(await admin.locator('[data-editor-html]').inputValue()).includes('A professionally documented'))
        throw new Error('Builder Studio formatted text failed to synchronize');
      admin.once('dialog', dialog=>dialog.accept('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
      await admin.locator('[data-editor-action="youtube"]').click();
      const video=admin.locator('[data-editor-surface] iframe');
      if(!(await video.count()) || !(await video.getAttribute('src')).includes('youtube-nocookie.com/embed/dQw4w9WgXcQ'))
        throw new Error('YouTube link did not produce an allowlisted embedded preview');
      await admin.locator('[data-editor-action="source"]').click();
      await admin.locator('[data-editor-source]').fill(
        '<p>Professionally documented original software application for verified customers and owners.</p>'
        +'<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe>'
        +'<script>alert(1)</script>');
      await admin.locator('[data-editor-action="apply-source"]').click();
      try {
        await admin.locator('[data-editor-source]').waitFor({state:'hidden',timeout:15000});
      } catch (_) {
        const failure=await admin.locator('[data-editor-source-status]').textContent();
        throw new Error('Sanitized HTML preview failed: '+failure);
      }
      if(!(await admin.locator('[data-editor-surface]').isVisible())
        || await admin.locator('[data-editor-surface] script').count()
        || !(await admin.locator('[data-editor-surface] iframe').count()))
        throw new Error('HTML source apply did not safely sanitize and preview the YouTube frame');
      checks+=3;
      await admin.locator('input[name="featured_kind"][value="color"]').check({force:true});
      await admin.locator('input[data-featured-color]').evaluate(el=>{el.value='#126abc';el.dispatchEvent(new Event('input',{bubbles:true}));});
      if(!(await admin.locator('[data-featured-preview]').getByText('#126ABC').isVisible()))
        throw new Error('Builder Studio chosen color is not visible in preview');
      if(!(await admin.locator('button[data-builder-copy-url]').isDisabled()))
        throw new Error('Unsaved builder item should not invent a shareable URL');
      checks+=3;

      for(const viewport of [{width:1440,height:900},{width:820,height:1180},{width:390,height:844}]){
        await admin.setViewportSize(viewport);
        for(const theme of ['light','dark']){
          await admin.evaluate(value=>document.documentElement.dataset.theme=value,theme);
          const dimensions=await admin.evaluate(()=>({
            scroll:document.documentElement.scrollWidth,
            width:window.innerWidth,
            editor:!!document.querySelector('.studio-editor-toolbar:not([hidden])'),
          }));
          if(!dimensions.editor || dimensions.scroll>dimensions.width+5)
            throw new Error('Builder Studio overflow/editor regression: '+JSON.stringify({viewport,theme,dimensions}));
          checks++;
          if((viewport.width===1440 || viewport.width===390) && theme==='dark')
            await admin.screenshot({path:out+'/builder-studio-'+viewport.width+'-'+theme+'.png',fullPage:true});
        }
      }
      await admin.setViewportSize(device.viewport);
      // Verify the same native modal positioning in every public/private layout.
      // These temporary dialogs never change application data.
      for(const workspacePath of ['/en','/en/dashboard','/en/account','/en/developer','/en/studio']){
        await admin.goto(origin+workspacePath,{waitUntil:'networkidle'});
        for(const width of [1440,390]){
          await admin.setViewportSize({width,height:900});
          const bounds=await admin.evaluate(()=>{
            const dialog=document.createElement('dialog');
            dialog.className='config-dialog';
            dialog.innerHTML='<h2>Modal alignment check</h2><p>Dialog should remain centered in the viewport.</p>';
            document.body.appendChild(dialog);
            dialog.showModal();
            const box=dialog.getBoundingClientRect();
            const value={centerX:box.x+box.width/2,centerY:box.y+box.height/2,screenX:innerWidth/2,screenY:innerHeight/2};
            dialog.close();
            dialog.remove();
            return value;
          });
          if(Math.abs(bounds.centerX-bounds.screenX)>32 || Math.abs(bounds.centerY-bounds.screenY)>32)
            throw new Error('Dialog off-center in '+workspacePath+': '+JSON.stringify(bounds));
          checks++;
        }
      }
      await admin.setViewportSize(device.viewport);
      // Check visual distinction of the light sidebar and selected menu,
      // then sign out through the real CSRF-protected account dropdown.
      await admin.goto(origin+'/en/dashboard',{waitUntil:'networkidle'});
      await admin.evaluate(() => {
        localStorage.setItem('bambodia-theme','light');
        document.documentElement.dataset.theme='light';
      });
      const visual=await admin.evaluate(() => {
        const aside=document.querySelector('.workspace-sidebar');
        const item=document.querySelector('.workspace-nav-link.active');
        const styles=(el)=>getComputedStyle(el);
        return {
          sidebar:styles(aside).backgroundColor,
          sidebarText:styles(aside).color,
          active:styles(item).backgroundColor,
          activeText:styles(item).color,
        };
      });
      if(visual.sidebar===visual.active || visual.sidebar==='rgba(0, 0, 0, 0)')
        throw new Error('Light mode menu and active item lack distinct backgrounds: '+JSON.stringify(visual));

      await admin.locator('.workspace-account-menu summary').click();
      if(!(await admin.locator('.workspace-account-panel form button[type="submit"]').isVisible()))
        throw new Error('Secure Sign out is missing in profile dropdown');
      await admin.locator('.workspace-account-panel form button[type="submit"]').click();
      await admin.waitForLoadState('networkidle');
      await admin.goto(origin+'/en/developer',{waitUntil:'networkidle'});
      if(!admin.url().includes('/login'))
        throw new Error('Developer route did not require authentication after logout');
      checks+=8;
      await adminContext.close();

      const creatorContext=await browser.newContext({viewport:device.viewport});
      const creator=await creatorContext.newPage();
      await creator.goto(origin+'/en/login',{waitUntil:'networkidle'});
      await creator.locator('input[name="email"]').fill('browser.creator@example.test');
      await creator.locator('input[name="password"]').fill('BrowserOnlyPassword123!');
      await creator.locator('form.auth-form button[type="submit"]').click();
      await creator.waitForURL(/\/en\/creator$/,{timeout:15000});
      if(!(await creator.getByRole('heading',{name:'Your recent submissions'}).isVisible()))
        throw new Error('Creator private submissions overview missing');
      if(!(await creator.getByRole('heading',{name:'Open client conversations'}).isVisible()))
        throw new Error('Creator private client conversation overview missing');
      if(await creator.locator('.workspace-overview-metric').count()<5)
        throw new Error('Creator dashboard stats incomplete');
      checks+=3;
      if(await creator.locator('body').getAttribute('data-workspace')!=='creator')
        throw new Error('Creator workspace route did not render correctly');

      const verifyCreatorOrder=async()=>{
        const layout=await creator.evaluate(()=>{
          const root=document.querySelector('.studio-dashboard');
          const sections=[root.querySelector('#studio-analytics'),root.querySelector('.workspace-overview-grid'),root.querySelector('#creator-actions').closest('section')];
          const headings=[root.querySelector('#studio-analytics-title'),root.querySelector('#creator-actions')];
          const typography=headings.map(el=>{const s=getComputedStyle(el);return [s.fontFamily,s.fontSize,s.fontWeight,s.lineHeight,s.letterSpacing]});
          return {introRemoved:!root.querySelector('.page-intro')&&root.firstElementChild===sections[0],ordered:sections.every((el,i)=>i===0||!!(sections[i-1].compareDocumentPosition(el)&Node.DOCUMENT_POSITION_FOLLOWING)),typography,metrics:root.querySelectorAll('.workspace-overview-metric').length,charts:root.querySelectorAll('#studio-analytics [data-chart]').length,filters:root.querySelectorAll('#studio-analytics [data-filter-type],#studio-analytics [data-filter-period]').length};
        });
        if(!layout.introRemoved||!layout.ordered||layout.typography.some(t=>JSON.stringify(t)!==JSON.stringify(layout.typography[0]))||layout.metrics!==7||layout.charts!==8||layout.filters!==8)
          throw new Error('Creator dashboard order, heading or original analytics integrity failed: '+JSON.stringify(layout));
      };
      if(await creator.locator('[data-role-dashboard],link[href*="role-dashboard-overview.css"],script[src*="role-dashboard-overview.js"]').count())
        throw new Error('Creator Studio must not load the new dashboards or assets');
      await verifyCreatorOrder();
      await verifyResponsivePerformanceFilters(creator);
      const creatorViewport=creator.viewportSize();
      try {
        for(const width of [1440,1100,390]){
          await creator.setViewportSize({width,height:900});
          await creator.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
          const stack=await creator.evaluate(()=>{
            const root=document.querySelector('.studio-dashboard');
            const group=root.querySelector('.studio-chart-metric-stack');
            const pipeline=root.querySelector('[data-chart="pipeline"]').closest('.studio-chart-card');
            const cards=[...group.querySelectorAll('.workspace-overview-metric')];
            const rect=el=>{const {x,y,width,height,right,bottom}=el.getBoundingClientRect();return {x,y,width,height,right,bottom}};
            return {group:rect(group),pipeline:rect(pipeline),cards:cards.map(rect),labels:cards.map(el=>el.querySelector('.workspace-overview-metric-label').textContent.trim()),remaining:root.querySelectorAll('.workspace-overview-grid > .workspace-overview-metric').length,links:cards.every(el=>el.tagName==='A'&&el.hasAttribute('href')),viewport:document.documentElement.clientWidth};
          });
          if(stack.cards.length!==3||stack.remaining!==4||!stack.links||JSON.stringify(stack.labels)!==JSON.stringify(['Product drafts and rejections','Products awaiting review','Open client inquiries'])||stack.cards.some(r=>r.width<1||r.height<130||r.right>stack.viewport+2))
            throw new Error('Creator relocated cards missing or clipped: '+JSON.stringify(stack));
          if(width>1250){
            if(Math.abs(stack.group.y-stack.pipeline.y)>2||Math.abs(stack.group.bottom-stack.pipeline.bottom)>2||Math.abs(stack.group.width-stack.pipeline.width)>2||stack.group.x<=stack.pipeline.right||stack.cards.some((r,i)=>Math.abs(r.x-stack.group.x)>2||Math.abs(r.width-stack.group.width)>2||(i>0&&r.y<stack.cards[i-1].bottom)))
              throw new Error('Creator pipeline fourth-column vertical stack misaligned: '+JSON.stringify(stack));
          }else if(stack.group.y<stack.pipeline.bottom-2){
            throw new Error('Creator metric stack overlaps charts on narrow viewport: '+JSON.stringify(stack));
          }
        }
      } finally {await creator.setViewportSize(creatorViewport);}
      await verifyGlassSidebar(creator,'creator');
      await creator.goto(origin+'/en/builder?type=product',{waitUntil:'networkidle'});
      await creator.locator('#studio-title').fill('Browser QA private release draft');
      await creator.locator('[data-editor-surface]').fill('Disposable browser QA product with sufficient description text to save privately.');
      await Promise.all([creator.waitForURL(/\/builder\?=\d{9}$/),creator.getByRole('button',{name:'Save Draft',exact:true}).click()]);
      const release=creator.locator('[data-original-release-draft]');
      await release.locator('[name="version"]').fill('9.2');
      await release.locator('[name="target"]').selectOption('windows-x64');
      await release.locator('[name="release_notes"]').fill('Unfinished notes');
      await release.locator('[name="rights_evidence"]').fill('Draft evidence');
      await release.locator('[name="rights_source_url"]').fill('https://example.test/evidence');
      await release.locator('[name="shared_update"]').uncheck();
      await release.locator('[name="rights_attested"]').check();
      await release.locator('[name="artifact"]').setInputFiles({
        name:'draft-only.txt',mimeType:'text/plain',buffer:Buffer.from('Not an upload; save metadata only.'),
      });
      const mainDraft=creator.getByRole('button',{name:'Save Draft',exact:true});
      await Promise.all([creator.waitForNavigation({waitUntil:'networkidle'}),mainDraft.click()]);
      if(await release.locator('[name="version"]').inputValue()!=='9.2' ||
         await release.locator('[name="target"]').inputValue()!=='windows-x64' ||
         await release.locator('[name="release_notes"]').inputValue()!=='Unfinished notes' ||
         await release.locator('[name="rights_evidence"]').inputValue()!=='Draft evidence' ||
         await release.locator('[name="rights_source_url"]').inputValue()!=='https://example.test/evidence' ||
         await release.locator('[name="shared_update"]').isChecked() ||
         !await release.locator('[name="rights_attested"]').isChecked() ||
         await release.locator('[name="artifact"]').evaluate(el=>el.files.length)!==0)
        throw new Error('Original release details did not survive Save Draft');
      await release.locator('[name="release_notes"]').fill('');
      await release.locator('[name="rights_attested"]').uncheck();
      await Promise.all([creator.waitForNavigation({waitUntil:'networkidle'}),creator.getByRole('button',{name:'Save release draft',exact:true}).click()]);
      if(await release.locator('[name="release_notes"]').inputValue()!=='' || await release.locator('[name="rights_attested"]').isChecked())
        throw new Error('Release draft could not save clearing a field or unchecking rights');
      await creator.goto(origin+'/en/builder?=197483529',{waitUntil:'networkidle'});
      const featuredSelect=creator.locator('[data-featured-media]');
      const featuredImage=creator.locator('[data-featured-preview] img');
      const savedCover=await featuredSelect.locator('option[selected]').getAttribute('value');
      if(!savedCover
        || await featuredSelect.inputValue()!==savedCover
        || await featuredImage.getAttribute('alt')!=='Original approved browser acceptance preview')
        throw new Error('Builder cleared the stored cover from the creator’s draft');
      const submittedCover=await featuredSelect.evaluate(select=>new FormData(select.form).get(select.name));
      if(submittedCover!==savedCover)
        throw new Error('Builder excluded the stored cover from the draft form');
      await creator.locator('.studio-media-option:has(input[value="video"])').click();
      if(await featuredSelect.inputValue()!=='' || await featuredImage.count())
        throw new Error('Builder retained an incompatible image after switching to video');
      checks+=3;

      // Tab navigation uses real deep-linkable server URLs but switches only
      // the resource detail shell (no full-page redirect in JavaScript mode).
      await creator.goto(origin+'/search?type=service',{waitUntil:'networkidle'});
      const serviceLink=creator.locator('article.marketplace-card a.marketplace-card-art').first();
      if(!(await serviceLink.isVisible()))
        throw new Error('Authenticated detail test service missing');
      await serviceLink.click();
      await creator.waitForURL(/\/service\?=/);
      await creator.locator('.premium-detail-tabs a', {hasText:'Comment'}).click();
      await creator.waitForURL(/\/detail\/service\/[^/]+\/comments/);
      if(!(await creator.locator('.premium-detail-tabs a[aria-current="page"]',{hasText:'Comment'}).isVisible()) ||
         !(await creator.getByRole('heading',{name:'Community conversation'}).isVisible()))
        throw new Error('Comment tab did not retain shared detail navigation');
      await creator.locator('.premium-detail-tabs a',{hasText:'Support'}).click();
      await creator.waitForURL(/\/detail\/service\/[^/]+\/support/);
      if(!(await creator.getByRole('heading',{name:'Support resources'}).isVisible()) ||
         !(await creator.locator('.premium-detail-tabs a[aria-current="page"]',{hasText:'Support'}).isVisible()))
        throw new Error('Support tab lost the shared navigation or resources');
      await creator.locator('.premium-detail-tabs a',{hasText:'Overview'}).click();
      await creator.waitForURL(/\/service\?=/);
      if(!(await creator.locator('.premium-showcase').isVisible()))
        throw new Error('Overview tab failed to restore featured media');
      checks+=5;

      await creator.screenshot({path:out+'/desktop-creator-workspace.png',fullPage:false});
      await creator.goto(origin+'/en/studio/products?status=draft',{waitUntil:'networkidle'});
      if(!(await creator.locator('[aria-label="Your products by status"] a[aria-current="page"]').count()))
        throw new Error('Creator product status filter missing');
      const inboxResponse=await creator.goto(origin+'/en/studio/inquiries?status=open',{waitUntil:'networkidle'});
      if(inboxResponse?.status()!==200)
        throw new Error('Localized creator inquiry inbox failed: HTTP '+inboxResponse?.status()+' at '+creator.url());
      if(!(await creator.locator('[aria-label="Private conversation status"] a[aria-current="page"]').count()))
        throw new Error('Creator inquiry inbox filter missing at '+creator.url());
      checks+=4;
      await creatorContext.close();
    }
    await context.close();
  }
  console.log('PASS: '+checks+' responsive page and authenticated-collection checks (browser emulation only).');
} finally{
  await browser.close();
}
