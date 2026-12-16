-- Samakan audience token OAuth (RFC 8707) dengan URL MCP kanonik /mcp.
-- /mcp.php tetap dilayani sebagai alias, tetapi nilai tersimpan memakai bentuk kanonik.
-- Idempoten: hanya menyentuh baris yang masih berakhiran /mcp.php.

UPDATE mcp_oauth_codes
   SET resource = regexp_replace(resource, '/mcp\.php$', '/mcp')
 WHERE resource LIKE '%/mcp.php';

UPDATE mcp_oauth_tokens
   SET resource = regexp_replace(resource, '/mcp\.php$', '/mcp')
 WHERE resource LIKE '%/mcp.php';
