import re,html,sys
t=open(sys.argv[1],encoding=sys.argv[2] if len(sys.argv)>2 else 'utf-8',errors='replace').read()
t=re.sub(r'<script.*?</script>|<style.*?</style>','',t,flags=re.S|re.I)
t=re.sub(r'<a [^>]*href="([^"]*)"[^>]*>',r' [\1] ',t)
t=re.sub(r'<[^>]+>','\n',t);t=html.unescape(t)
print(re.sub(r'\n\s*\n+','\n',t))
