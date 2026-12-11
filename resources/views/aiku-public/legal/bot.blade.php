<x-aiku-public.layout title="AikuSiteAuditBot — aiku" description="What AikuSiteAuditBot is, how it crawls your website and how to block it with robots.txt.">
    <div class="narrow">
        <article class="post">
            <div class="eyebrow">Crawler</div>
            <h1 style="font-size:clamp(34px,4.6vw,52px)">AikuSiteAuditBot</h1>
            <div class="meta">Last updated 9 December 2026</div>
            <div class="body">
                <p>AikuSiteAuditBot is the crawler of aiku. It runs SEO site audits: it reads the public pages of a website the way a search engine does, to find broken pages and links, missing titles, slow responses and similar issues. Our SEO team uses it on our own websites and on the websites of clients, prospects and competitors they audit.</p>
                <p>It identifies itself with this user agent:</p>
                <pre><code>AikuSiteAuditBot/1.0 (+https://aiku.io/bot)</code></pre>

                <h2>How it behaves</h2>
                <ul>
                    <li><strong>robots.txt is always respected.</strong> It follows the rules for <code>AikuSiteAuditBot</code>, or the rules for <code>*</code> when there are none for it.</li>
                    <li><strong>Crawl-delay is honoured.</strong> Without one, it asks for one page at a time, about two pages a second.</li>
                    <li><strong>It stays on one host.</strong> It starts from the address your domain redirects to and does not follow links to other subdomains. A free audit stops after 500 pages.</li>
                    <li><strong>It backs off.</strong> When your site answers 429 or 503 it pauses for longer each time, and after five such answers in a row it stops.</li>
                    <li><strong>It takes no for an answer.</strong> When your site refuses it (401, 403 or a firewall challenge) it stops and never retries pretending to be a browser.</li>
                    <li><strong>It only reads.</strong> It does not log in, fill in forms or run anything on your server. It checks the links and images your pages use with one request each.</li>
                </ul>

                <h2>How to block it</h2>
                <p>Add this to the robots.txt at the root of your website:</p>
                <pre><code>User-agent: AikuSiteAuditBot
Disallow: /</code></pre>
                <p>To let it in but more slowly, give it a delay in seconds between requests instead:</p>
                <pre><code>User-agent: AikuSiteAuditBot
Crawl-delay: 5</code></pre>
                <p>Changes apply from the next audit, which reads your robots.txt again before it requests any page.</p>

                <h2>Contact</h2>
                <p>Questions or complaints about the crawler: <a href="mailto:hello@aiku.io">hello@aiku.io</a>. Please include your domain and, if you can, the time of the visits from your logs.</p>
            </div>
        </article>
    </div>
</x-aiku-public.layout>
