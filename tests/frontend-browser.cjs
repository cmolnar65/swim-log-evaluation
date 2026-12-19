// Exercises the real WordPress login, private screens and forms with synthetic users.
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

function wpEval(code) {
  return execFileSync('wp-env', ['run','cli','wp','eval',code], {encoding:'utf8', maxBuffer:4*1024*1024});
}
function phpString(s) { return "'" + s.replace(/\\/g,'\\\\').replace(/'/g,"\\'") + "'"; }
function fixture() {
  const suffix = crypto.randomBytes(8).toString('hex');
  const password = crypto.randomBytes(24).toString('hex');
  const names = ['owner','other'].map(n=>'swimlog_front_'+n+'_'+suffix);
  const code = '$names=array('+names.map(phpString).join(',')+'); $password='+phpString(password)+'; '+
    'foreach($names as $name){$id=wp_insert_user(array("user_login"=>$name,"user_pass"=>$password,"user_email"=>$name."@example.test","role"=>"subscriber")); if(is_wp_error($id))throw new Exception($id->get_error_message()); '+
    '$u=new WP_User($id); foreach(array("swimlog_view_own_results","swimlog_manage_own_workouts","swimlog_upload_workouts","swimlog_manage_own_events","swimlog_manage_own_locations") as $cap)$u->add_cap($cap); } '+
    'echo "SWIMLOG_BROWSER_BASE=".base64_encode(wp_json_encode(array(home_url("/swimlog/"),site_url("/wp-login.php")))).";";';
  const output = wpEval(code);
  const match = output.match(/SWIMLOG_BROWSER_BASE=([A-Za-z0-9+/=]+);/);
  if (!match) throw Error('Could not read the synthetic WordPress fixture.');
  const [base,login] = JSON.parse(Buffer.from(match[1],'base64').toString());
  return {base,login,names,password};
}
function cleanup(names) {
  wpEval('require_once ABSPATH."wp-admin/includes/user.php"; $names=array('+names.map(phpString).join(',')+'); '+
    'foreach($names as $name){$u=get_user_by("login",$name); if(!$u)continue; '+
    'foreach(\\SwimLogEvaluation\\Swim_Goals::list_for_user($u->ID) as $g)\\SwimLogEvaluation\\Swim_Goals::delete_for_user($g["id"],$u->ID); wp_delete_user($u->ID); }');
}
async function signIn(page, base, name, password) {
  await page.goto(base+'goals/');
  assert.match(new URL(page.url()).pathname,/wp-login\.php$/);
  await page.locator('#user_login').fill(name);
  await page.locator('#user_pass').fill(password);
  await Promise.all([
    page.waitForURL(url=>url.pathname.includes('/swimlog/')),
    page.locator('#wp-submit').click()
  ]);
}
async function runScenario(f, mobile, write) {
  const browser = await chromium.launch({headless:true, ...(process.env.SWIMLOG_CHROMIUM_PATH ? {executablePath:process.env.SWIMLOG_CHROMIUM_PATH} : {})});
  try {
    const context = await browser.newContext(mobile ? {viewport:{width:390,height:844},isMobile:true,hasTouch:true} : {viewport:{width:1440,height:1000}});
    const page = await context.newPage(), errors = [];
    page.on('pageerror',e=>errors.push(e.message));
    page.on('response',r=>{if(r.status()>=400 && ['script','stylesheet'].includes(r.request().resourceType())) errors.push(r.url()+' '+r.status());});
    await signIn(page,f.base,f.names[0],f.password);
    for (const [slug,title] of [
      ['','Calendar'],['workouts/','Workout Log'],['goals/','Goals'],['events/','Events'],
      ['prescriptions/','Structured Workouts'],['settings/','Settings'],['sync-health/','Synchronization Health'],
      ['manual/','Add Workout'],['import/','Import Workout'],['training-pdf/','Import Training Plan PDF'],
      ['personal-bests/','Personal Bests'],['compare-bests/','Compare Personal Bests'],
      ['pace/','Pace Consistency'],['repeats/','Repeat-set Analysis'],['efficiency/','Efficiency Trends'],
      ['training-balance/','Training Balance'],['training-volume/','Training Volume'],
      ['training-trends/','Training Trends'],['pool-analytics/','Pool Analytics'],
      ['swim-evaluation/','Swim Evaluation'],['locations/','Settings']
    ]) {
      const response = await page.goto(f.base+slug);
      assert.equal(response.status(),200,slug);
      assert.match(await page.title(),new RegExp(title),slug);
      assert.equal(await page.locator('link#swimlog-frontend-app-css').count(),1,'app CSS on '+slug);
      assert.equal(await page.locator('script#swimlog-frontend-navigation-js').count(),1,'navigation script on '+slug);
      if (slug==='manual/') assert.equal(await page.locator('script#swimlog-frontend-manual-entry-js').count(),1);
      if (slug==='prescriptions/' || slug==='training-pdf/') {
        assert.equal(await page.locator('link#swimlog-frontend-structured-css').count(),1);
        if (slug==='prescriptions/') {
          await page.goto(f.base+'prescriptions/?edit_structure=new');
          assert.equal(await page.locator('script#swimlog-frontend-structured-js').count(),1,'structure editor script');
        }
      }
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,'horizontal overflow on '+slug);
    }
    if (write) {
      await page.goto(f.base+'goals/');
      await page.locator('textarea[name="goal_text"]').fill('In the month of December 2090:\nSwim 5K during the month');
      await page.getByRole('button',{name:'Preview goals'}).click();
      await page.getByText('1 goals validated').waitFor();
      await page.getByRole('button',{name:'Import 1 goals'}).click();
      await page.getByText('Goals imported.').waitFor();
      await page.getByRole('heading',{name:'Swim 5K during the month'}).waitFor();
      await page.goto(f.base+'settings/');
      for(let i=0;i<5;i++) await page.locator('#hr-zone-'+(i+1)).fill(String(80+i*20));
      await page.locator('form.settings-form button[type="submit"], form.settings-form button:not([type])').first().click();
      await page.waitForURL(url=>url.searchParams.get('settings_saved')==='1');
      await page.goto(f.base+'settings/');
      for(let i=0;i<5;i++) assert.equal(await page.locator('#hr-zone-'+(i+1)).inputValue(),String(80+i*20));
      const other = await browser.newContext(), otherPage=await other.newPage();
      await signIn(otherPage,f.base,f.names[1],f.password);
      assert.equal(await otherPage.getByRole('heading',{name:'Swim 5K during the month'}).count(),0);
      await otherPage.goto(f.base+'settings/');
      assert.equal(await otherPage.locator('#hr-zone-1').inputValue(),'');
      await other.close();
    }
    assert.deepEqual(errors,[]);
    await context.close();
    console.log((mobile?'Mobile':'Desktop')+' Swim Log browser checks passed.');
  } finally { await browser.close(); }
}
module.exports = {runScenario};
if (require.main === module) (async()=>{
  let f;
  try { f=fixture(); await runScenario(f,false,true); await runScenario(f,true,false); }
  finally { if(f) cleanup(f.names); }
})().catch(e=>{console.error(e);process.exitCode=1;});
